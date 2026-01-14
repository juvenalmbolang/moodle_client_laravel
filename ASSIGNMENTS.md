# Documentation des Corrections - Synchronisation des Assignments Moodle

**Date** : 14 janvier 2026  
**Problème initial** : Les devoirs (assignments) Moodle ne sont pas synchronisés en base de données locale, bien qu'ils existent sur le serveur Moodle 5.0.

---

## Table des matières
1. [Diagnostic du problème](#diagnostic-du-problème)
2. [Fichiers modifiés](#fichiers-modifiés)
3. [Détail des modifications](#détail-des-modifications)
4. [Tests et validation](#tests-et-validation)
5. [Commandes utiles](#commandes-utiles)

---

## Diagnostic du problème

### Problèmes identifiés

#### 1. Erreur SQL : Champ `modplural` obligatoire
```
SQLSTATE[HY000]: General error: 1364 Field 'modplural' doesn't have a default value
```
- **Cause** : La table `modules` avait des champs (`modplural`, `downloadcontent`, `file_path`) non-nullable sans valeur par défaut
- **Impact** : Échec de l'insertion des modules, bloquant toute la synchronisation des sections et assignments
- **Solution** : Migration pour rendre ces champs nullable

#### 2. API `mod_assign_get_assignments` inaccessible
```json
{
  "courses": [],
  "warnings": [{
    "warningcode": "2",
    "message": "User is not enrolled or does not have requested capability"
  }]
}
```
- **Cause** : L'utilisateur du token webservice n'est pas inscrit au cours
- **Impact** : Impossible de récupérer les assignments via cette API
- **Solution** : Utiliser les données de `core_course_get_contents` comme fallback (qui fonctionne)

#### 3. Modèle Assignment incomplet
- **Cause** : Absence du champ `moodle_id` et d'autres champs nécessaires pour stocker les données Moodle
- **Impact** : Impossible de créer/mettre à jour les assignments en base
- **Solution** : Migration pour ajouter les champs manquants + mise à jour du modèle

#### 4. Contrôleur utilisant Module au lieu d'Assignment
- **Cause** : `AssignmentController` utilisait `Module::all()` au lieu de la table `assignments`
- **Impact** : Tentative de lecture de propriété `name` sur null
- **Solution** : Utiliser le modèle `Assignment` avec eager loading des relations

---

## Fichiers modifiés

| Fichier | Type | Description |
|---------|------|-------------|
| `database/migrations/2025_01_14_100000_add_moodle_fields_to_assignments_table.php` | Migration | Ajout des champs Moodle à la table assignments |
| `database/migrations/2025_01_14_110000_fix_modules_table_nullable_fields.php` | Migration | Correction des champs obligatoires de la table modules |
| `app/Models/Assignment.php` | Modèle | Ajout des champs fillable + relations |
| `app/Services/MoodleAssignmentService.php` | Service | Refonte complète de la synchronisation |
| `app/Jobs/SynchronizeMoodleData.php` | Job | Ajout de la collecte des modules assign + appel fallback |
| `app/Console/Commands/DiagnoseMoodleSync.php` | Commande | Nouvelle commande de diagnostic |
| `app/Console/Commands/SyncMoodleNow.php` | Commande | Nouvelle commande de sync immédiate |
| `app/Http/Controllers/AssignmentController.php` | Contrôleur | Utilisation du modèle Assignment |
| `resources/views/assignments/index.blade.php` | Vue | Gestion des valeurs null |

---

## Détail des modifications

### 1. Migration : `add_moodle_fields_to_assignments_table.php`

**Objectif** : Ajouter les champs nécessaires pour stocker les données d'assignments Moodle.

**Champs ajoutés** :
```php
$table->unsignedBigInteger('moodle_id')->nullable()->unique()->after('id');
$table->unsignedBigInteger('cmid')->nullable()->after('moodle_id');
$table->foreignId('course_id')->nullable()->after('module_id')->constrained()->onDelete('cascade');
$table->text('intro')->nullable()->after('name');
$table->text('activity')->nullable()->after('intro');
$table->timestamp('allowsubmissionsfromdate')->nullable()->after('duedate');
$table->timestamp('cutoffdate')->nullable()->after('allowsubmissionsfromdate');
$table->timestamp('gradingduedate')->nullable()->after('cutoffdate');
$table->integer('maxattempts')->default(1)->after('gradingduedate');
$table->integer('grade')->default(100)->after('maxattempts');
```

**Pourquoi** :
- `moodle_id` : Identifiant unique de l'assignment dans Moodle (correspond à `instance` dans l'API)
- `cmid` : Course Module ID pour lier au module Moodle
- `course_id` : Relation directe avec le cours (important car un assignment peut ne pas avoir de module local)
- `intro`, `activity` : Description et instructions du devoir
- Dates diverses : Gestion des échéances et périodes de soumission
- `maxattempts`, `grade` : Paramètres de notation

**Modifications** :
- `module_id` rendu nullable (un assignment peut exister sans module local)
- `duedate` rendu nullable (certains devoirs n'ont pas de date limite)
- `attemptnumber` rendu nullable avec valeur par défaut 0

---

### 2. Migration : `fix_modules_table_nullable_fields.php`

**Objectif** : Corriger l'erreur SQL bloquant l'insertion des modules.

**Modifications** :
```php
$table->string('modplural')->nullable()->default(null)->change();
$table->boolean('downloadcontent')->nullable()->default(true)->change();
$table->string('file_path')->nullable()->change();
```

**Pourquoi** :
- Ces champs n'étaient pas fournis dans le Job de synchronisation
- Sans valeur par défaut et non-nullable, MySQL refusait l'insertion
- La synchronisation s'arrêtait silencieusement à cause du try/catch dans le Job

**Impact** :
- Déblocage de l'insertion des modules
- Synchronisation complète des 6 sections au lieu d'1 seule

---

### 3. Modèle : `Assignment.php`

**Objectif** : Adapter le modèle pour gérer les données Moodle.

**Champs fillable ajoutés** :
```php
'moodle_id', 'cmid', 'course_id', 'intro', 'activity',
'allowsubmissionsfromdate', 'cutoffdate', 'gradingduedate',
'maxattempts', 'grade'
```

**Casts ajoutés** :
```php
'allowsubmissionsfromdate' => 'datetime',
'cutoffdate' => 'datetime',
'gradingduedate' => 'datetime',
```

**Relations ajoutées** :
```php
public function course() {
    return $this->belongsTo(Course::class);
}
```

**Scopes ajoutés** :
```php
public function scopeFromMoodle($query) {
    return $query->whereNotNull('moodle_id');
}

public function scopeForMoodleCourse($query, int $moodleCourseId) {
    return $query->whereHas('course', function ($q) use ($moodleCourseId) {
        $q->where('moodle_id', $moodleCourseId);
    });
}
```

**Pourquoi** :
- Permettre le stockage de toutes les données Moodle
- Faciliter les requêtes avec les scopes
- Gérer la relation directe avec Course (au cas où module_id est null)

---

### 4. Service : `MoodleAssignmentService.php`

#### Import ajouté :
```php
use App\Models\Assignment;
use App\Models\Course;
```

#### Méthode `syncAssignmentsWithModules()` - Refonte complète

**Avant** :
- Appelait `mod_assign_get_assignments` (échoue si utilisateur non inscrit)
- Enrichissait uniquement le modèle `Module`
- Ne créait pas d'entrées dans la table `assignments`

**Après** :
```php
public function syncAssignmentsWithModules(int $moodleCourseId): void
{
    // 1. Récupérer le cours local
    $course = Course::where('moodle_id', $moodleCourseId)->first();
    
    // 2. Récupérer assignments depuis API
    $assignments = $this->getAssignmentsByCourseId($moodleCourseId);
    
    // 3. Pour chaque assignment
    foreach ($assignments as $assignmentData) {
        // Rechercher module correspondant
        $module = $this->findCorrespondingModule($cmid, $name, $moodleCourseId);
        
        // Parser les dates
        $duedate = $this->parseTimestamp($assignmentData['duedate'] ?? null);
        
        // CRÉER/METTRE À JOUR dans table assignments
        $assignment = Assignment::updateOrCreate(
            ['moodle_id' => $assignmentId],
            [
                'cmid' => $cmid,
                'name' => $name,
                'course_id' => $course->id,
                'module_id' => $module?->id,
                // ... tous les champs
            ]
        );
        
        // Enrichir le module si trouvé
        if ($module) {
            $module->update([...]);
        }
    }
    
    // 4. Supprimer les assignments orphelins
    Assignment::where('course_id', $course->id)
        ->whereNotNull('moodle_id')
        ->whereNotIn('moodle_id', $syncedMoodleIds)
        ->delete();
}
```

**Pourquoi** :
- **Créer des entrées Assignment** : Stockage permanent des devoirs Moodle
- **Lien avec Course** : Même sans module, l'assignment est accessible
- **Suppression des orphelins** : Maintien de la cohérence avec Moodle

#### Nouvelle méthode : `syncAssignmentsFromModuleData()`

```php
public function syncAssignmentsFromModuleData(array $assignModulesData): void
{
    foreach ($assignModulesData as $data) {
        $module = $data['module'];
        $modData = $data['modData'];
        $course = $data['course'];
        
        $cmid = $modData['id']; // CMID
        $instanceId = $modData['instance']; // Assignment ID Moodle
        
        // Extraire dates depuis customdata
        $customData = json_decode($modData['customdata'], true) ?? [];
        $duedate = $this->parseTimestamp($customData['duedate'] ?? null);
        
        // Créer assignment avec données limitées
        $assignment = Assignment::updateOrCreate(
            ['moodle_id' => $instanceId],
            [
                'cmid' => $cmid,
                'name' => $modData['name'],
                'course_id' => $course->id,
                'module_id' => $module->id,
                'duedate' => $duedate,
                // ...
            ]
        );
    }
}
```

**Pourquoi** :
- **Fallback** quand `mod_assign_get_assignments` échoue
- Utilise les données de `core_course_get_contents` (qui fonctionne toujours)
- Données limitées mais suffisantes pour afficher les devoirs

#### Méthode `findCorrespondingModule()` - Améliorée

**Stratégies de recherche** :
1. Par CMID exact
2. Par nom + appartenance au cours (avec mise à jour du moodle_id)

**Pourquoi** :
- Les modules peuvent être créés sans CMID
- Recherche intelligente pour éviter les doublons

---

### 5. Job : `SynchronizeMoodleData.php`

#### Méthode `syncContent()` - Modifications

**Ajouts** :
```php
// Nouveau : Collecter les modules assign
$assignModulesData = [];

foreach ($sectionsData as $sectionData) {
    $section = Section::updateOrCreate([...]);
    
    foreach ($sectionData['modules'] as $modData) {
        $module = Module::updateOrCreate(
            ['moodle_id' => $modData['id']],
            [
                'modplural' => $modData['modplural'] ?? null,  // NOUVEAU
                'downloadcontent' => $modData['downloadcontent'] ?? true,  // NOUVEAU
                // ...
            ]
        );
        
        // NOUVEAU : Collecter les modules assign
        if (($modData['modname'] ?? '') === 'assign') {
            $assignModulesData[] = [
                'module' => $module,
                'modData' => $modData,
                'course' => $course
            ];
        }
    }
}

// Sync assignments via API
$assignmentService->syncAssignmentsWithModules($course->moodle_id);

// NOUVEAU : Fallback avec données des modules
if (!empty($assignModulesData)) {
    $assignmentService->syncAssignmentsFromModuleData($assignModulesData);
}
```

**Pourquoi** :
- **Ajout de modplural/downloadcontent** : Éviter l'erreur SQL
- **Collecte des modules assign** : Préparer le fallback
- **Double synchronisation** : API principale + fallback garantissent les données

---

### 6. Commande : `DiagnoseMoodleSync.php` (Nouvelle)

**Objectif** : Diagnostiquer les problèmes de synchronisation Moodle.

**Fonctionnalités** :
```bash
php artisan moodle:diagnose --course=2
```

**Tests effectués** :
1. **Test API `core_course_get_contents`** :
   - Affiche les sections et modules trouvés
   - Compte les assignments de type `assign`
   - Affiche l'arborescence complète

2. **Test API `mod_assign_get_assignments`** :
   - Vérifie si l'API fonctionne
   - Détecte les problèmes de permissions

3. **Vérification base de données** :
   - Compte les sections synchronisées
   - Compte les assignments synchronisés
   - Compare avec les données API

**Pourquoi** :
- **Diagnostic rapide** : Identifier les problèmes en 10 secondes
- **Comparaison API vs DB** : Voir ce qui manque
- **URLs de test** : Faciliter les tests Postman/curl

---

### 7. Commande : `SyncMoodleNow.php` (Nouvelle)

**Objectif** : Synchroniser immédiatement sans passer par le queue.

**Fonctionnalités** :
```bash
# Tous les cours
php artisan moodle:sync-now

# Un cours spécifique
php artisan moodle:sync-now --course=2
```

**Avantages** :
- **Immédiat** : Pas besoin de queue worker
- **Verbeux** : Affiche la progression en temps réel
- **Débogage** : Plus facile à déboguer que le queue

**Utilisation** :
```php
private function syncCourse(Course $course, ...) {
    // 1. Récupérer sections
    $sectionsData = $sectionService->listerSectionsCours($course->moodle_id);
    
    // 2. Collecter modules assign
    $assignModulesData = [];
    foreach ($sectionsData as $sectionData) {
        // Sync sections + modules
        // Collecter assign modules
    }
    
    // 3. Sync assignments
    $assignmentService->syncAssignmentsWithModules($course->moodle_id);
    $assignmentService->syncAssignmentsFromModuleData($assignModulesData);
    
    // 4. Afficher résultat
    $assignmentsInDb = Assignment::where('course_id', $course->id)->count();
    $this->info("✅ Assignments en base: {$assignmentsInDb}");
}
```

**Pourquoi** :
- **Tests rapides** : Valider les corrections
- **Production** : Alternative au queue si nécessaire

---

### 8. Contrôleur : `AssignmentController.php`

#### Méthode `index()` - Correction

**Avant** :
```php
public function index()
{
    $modules = Module::all();
    $assignments = Module::all(); // ❌ ERREUR : Utilise Module au lieu d'Assignment
    $submissions = \App\Models\Submission::all();
    return view('assignments.index', compact('modules', 'assignments', 'submissions'));
}
```

**Après** :
```php
use App\Models\Assignment; // Import ajouté

public function index()
{
    // Modules de type 'assign' pour compatibilité
    $modules = Module::where('modname', 'assign')->get();
    
    // ✅ VRAI modèle Assignment avec eager loading
    $assignments = Assignment::with(['module', 'course'])->get();
    
    $submissions = \App\Models\Submission::all();
    
    return view('assignments.index', compact('modules', 'assignments', 'submissions'));
}
```

**Pourquoi** :
- **Modèle correct** : Utiliser la table `assignments` créée pour Moodle
- **Eager loading** : Éviter N+1 queries avec `with(['module', 'course'])`
- **Données complètes** : Récupérer tous les champs (intro, dates, etc.)

---

### 9. Vue : `assignments/index.blade.php`

#### Gestion des valeurs null

**Avant** :
```php
<td>{{ $assignment->module->name }}</td>
<!-- ❌ Erreur si module est null -->

<td>{{ \Carbon\Carbon::parse($assignment->duedate)->format('d/m/Y') }}</td>
<!-- ❌ Erreur si duedate est null -->
```

**Après** :
```php
<td class="px-6 py-4 text-sm text-gray-800">
    @if($assignment->module)
        {{ $assignment->module->name }}
    @elseif($assignment->course)
        <span class="text-gray-500 italic">{{ $assignment->course->shortname }}</span>
    @else
        <span class="text-gray-400">—</span>
    @endif
</td>

<td class="px-6 py-4 text-sm text-gray-800">
    @if($assignment->duedate)
        {{ \Carbon\Carbon::parse($assignment->duedate)->format('d/m/Y') }}
    @else
        <span class="text-gray-400">Non définie</span>
    @endif
</td>
```

**Pourquoi** :
- **module peut être null** : Certains assignments n'ont pas de module local lié
- **duedate peut être null** : Certains devoirs n'ont pas de date limite
- **Fallback intelligent** : Afficher le cours si pas de module

---

## Tests et validation

### Test 1 : Diagnostic initial
```bash
php artisan moodle:diagnose --course=2
```

**Résultat avant corrections** :
```
❌ ERREUR API: Exception du contrôle d'accès
📁 Sections en base: 1   (❌ devrait être 6)
📝 Assignments en base: 0 (❌ devrait être 1)
```

**Résultat après corrections** :
```
✅ Réponse reçue: 6 section(s)
   📊 Résumé: 3 modules dont 1 assignment(s)
✅ Cours local trouvé: ID 1 - Cours Test de Mathématiques
📁 Sections en base: 6   (✅)
   [2] Généralités
   [3] Nouvelle section
   [4] Nouvelle section
   [5] Nouvelle section
   [6] Nouvelle section
   [58] Nouvelle section
📝 Assignments Moodle en base: 1 (✅)
   [2] Premier devoir de test
```

### Test 2 : Synchronisation immédiate
```bash
php artisan moodle:sync-now --course=2
```

**Résultat** :
```
📚 Cours: Cours Test de Mathématiques (Moodle ID: 2)
   📁 Sections reçues: 6
      📝 Assignment trouvé: Premier devoir de test (CMID: 14, Instance: 2)
   ✅ Sections sync: 6, Modules sync: 3
   🔄 Tentative sync assignments via API...
   🔄 Sync fallback pour 1 assignment(s)...
   ✅ Assignments en base: 1
```

### Test 3 : Interface web
**URL** : http://127.0.0.1:8000/assignments

**Avant** :
```
Internal Server Error
ErrorException: Attempt to read property "name" on null
```

**Après** :
```
Page affichée correctement
Liste des devoirs avec :
- ID, Nom, Module/Cours, Date limite, Actions
```

---

## Commandes utiles

### Diagnostic
```bash
# Diagnostic complet d'un cours
php artisan moodle:diagnose --course=2

# Sans préciser de cours (affiche la liste)
php artisan moodle:diagnose
```

### Synchronisation
```bash
# Sync immédiate d'un cours
php artisan moodle:sync-now --course=2

# Sync tous les cours
php artisan moodle:sync-now

# Sync via queue (méthode normale)
# 1. Lancer le queue worker
php artisan queue:listen

# 2. Déclencher sync via l'interface web
# http://127.0.0.1:8000/sync
```

### Migrations
```bash
# Appliquer les nouvelles migrations
php artisan migrate

# Rollback si nécessaire
php artisan migrate:rollback --step=2
```

### Vérification base de données
```bash
# Via tinker
php artisan tinker

# Compter les assignments
>>> Assignment::count()
=> 1

# Voir les assignments avec relations
>>> Assignment::with(['module', 'course'])->get()

# Voir les sections d'un cours
>>> Course::find(1)->sections
```

---

## Résumé des changements

| Aspect | Avant | Après |
|--------|-------|-------|
| **Sections synchronisées** | 1/6 | 6/6 ✅ |
| **Assignments synchronisés** | 0/1 | 1/1 ✅ |
| **Erreur modules** | Field 'modplural' doesn't have a default value | Résolu ✅ |
| **API assignments** | Échec (utilisateur non inscrit) | Fallback avec core_course_get_contents ✅ |
| **Table assignments** | Pas utilisée | Stockage complet des données Moodle ✅ |
| **Interface /assignments** | Erreur 500 | Fonctionne ✅ |
| **Diagnostic** | Aucun outil | 2 commandes artisan ✅ |

---

## Architecture de la solution

```
┌─────────────────────────────────────────────────────────────────┐
│                      SYNCHRONISATION MOODLE                     │
└─────────────────────────────────────────────────────────────────┘
                                │
                                ▼
                    ┌───────────────────────┐
                    │ SynchronizeMoodleData │
                    │         (Job)         │
                    └───────────────────────┘
                                │
                 ┌──────────────┴──────────────┐
                 ▼                             ▼
    ┌────────────────────────┐    ┌────────────────────────┐
    │  MoodleSectionService  │    │ MoodleAssignmentService│
    │                        │    │                        │
    │ - listerSectionsCours  │    │ - syncAssignments...   │
    │   (core_course_get_    │    │ - syncFrom...Data      │
    │    contents)           │    │                        │
    └────────────────────────┘    └────────────────────────┘
                 │                             │
                 ▼                             ▼
    ┌────────────────────────┐    ┌────────────────────────┐
    │  Sections + Modules    │    │     Assignments        │
    │                        │    │                        │
    │ - Section::updateOr... │    │ - Assignment::updateO..│
    │ - Module::updateOr...  │    │ - Lien course_id       │
    │ - Collecte assign      │    │ - Lien module_id       │
    └────────────────────────┘    └────────────────────────┘
                 │                             │
                 └──────────────┬──────────────┘
                                ▼
                    ┌───────────────────────┐
                    │   Base de données     │
                    │                       │
                    │ - courses             │
                    │ - sections            │
                    │ - modules             │
                    │ - assignments ✨      │
                    └───────────────────────┘
```

---

## Points clés à retenir

1. **Double stratégie API** :
   - Tentative via `mod_assign_get_assignments` (données complètes)
   - Fallback via `core_course_get_contents` (données limitées mais fiables)

2. **Relations flexibles** :
   - Assignment → Course (toujours)
   - Assignment → Module (optionnel)
   - Permet de gérer tous les cas de figure

3. **Gestion des erreurs** :
   - Champs nullable pour éviter les crashes SQL
   - Try/catch pour continuer même en cas d'erreur
   - Logging détaillé pour diagnostic

4. **Outils de diagnostic** :
   - `moodle:diagnose` : État actuel
   - `moodle:sync-now` : Test immédiat
   - Logs détaillés dans `storage/logs/laravel.log`

5. **Performance** :
   - Eager loading des relations
   - updateOrCreate pour éviter doublons
   - Suppression des orphelins

---

**Fin de la documentation**
