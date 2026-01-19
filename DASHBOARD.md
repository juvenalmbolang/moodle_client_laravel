# Documentation - Corrections du Tableau de Bord

## Vue d'ensemble
Ce document détaille les corrections apportées au tableau de bord (`dashboard.blade.php`) pour résoudre les problèmes fonctionnels liés à la chronologie des activités, au calendrier des événements et au modal de création d'événements.

---

## Problèmes initiaux identifiés

### 1. Chronologie des activités (colonne gauche)
- ✅ Affichage statique (HTML codé en dur)
- ✅ Filtres "Échéance" et "Trier par" non fonctionnels
- ✅ Aucune donnée dynamique depuis la base de données

### 2. Calendrier des événements (colonne droite)
- ✅ Calendrier complètement vide
- ✅ Script JavaScript non exécuté (problème de directive Blade)
- ✅ API `/events` non accessible correctement
- ✅ Format de date incohérent entre serveur et client
- ✅ Sélecteur de cours sans écouteur d'événement

### 3. Modal "Nouvel événement"
- ✅ Bouton "Enregistrer" non fonctionnel
- ✅ Absence de gestion CSRF dans les requêtes fetch
- ✅ Credentials non transmis dans les requêtes AJAX

---

## Corrections apportées

### 1. Chronologie des activités

#### Fichier : `routes/web.php`
**Modifications :**
- Transformation de la closure du dashboard en fonction avec logique de filtrage
- Ajout de la récupération dynamique des assignments depuis la base de données
- Implémentation des filtres par échéance (all, overdue, 7d, 30d)
- Implémentation du tri par date ou par cours

```php
Route::get('/dashboard', function (\Illuminate\Http\Request $request) {
    $courses = Course::all();
    $categories = Category::all();

    // Initialiser la requête pour les assignments
    $query = Assignment::query();

    // 1. Filtrer par échéance
    $filter = $request->input('filter', 'all');
    switch ($filter) {
        case 'overdue':
            $query->where('duedate', '<', now());
            break;
        case '7d':
            $query->where('duedate', '>=', now())
                  ->where('duedate', '<=', now()->addDays(7));
            break;
        case '30d':
            $query->where('duedate', '>=', now())
                  ->where('duedate', '<=', now()->addDays(30));
            break;
        case 'all':
        default:
            $query->where('duedate', '>=', now());
            break;
    }

    // 2. Trier
    $sort = $request->input('sort', 'dates');
    switch ($sort) {
        case 'courses':
            $query->orderBy('course_id'); 
            break;
        case 'dates':
        default:
            $query->orderBy('duedate', 'asc');
            break;
    }

    $assignments = $query->take(5)->get();

    return view('dashboard', compact('courses', 'categories', 'assignments'));
})->middleware(['verified'])->name('dashboard');
```

#### Fichier : `resources/views/dashboard.blade.php`
**Modifications :**
- Ajout d'écouteurs `onchange` sur les selects de filtre
- Remplacement du bloc HTML statique par une boucle `@foreach`
- Affichage dynamique du statut (En retard / À venir)
- Préservation des valeurs sélectionnées avec `request('filter')` et `request('sort')`

```blade
<select id="timeline-filter" onchange="window.location.href='?filter='+this.value+'&sort={{ request('sort', 'dates') }}'">
    <option value="all" {{ request('filter') == 'all' ? 'selected' : '' }}>Toutes (à venir)</option>
    <option value="overdue" {{ request('filter') == 'overdue' ? 'selected' : '' }}>En retard</option>
    <option value="7d" {{ request('filter') == '7d' ? 'selected' : '' }}>7 jours</option>
    <option value="30d" {{ request('filter') == '30d' ? 'selected' : '' }}>30 jours</option>
</select>
```

---

### 2. Calendrier des événements et API

#### Fichier : `app/Models/Event.php`
**Ajout du cast datetime :**
```php
protected $casts = [
    'date' => 'datetime',
];
```

#### Fichier : `app/Http/Controllers/EventController.php`
**Corrections majeures :**

1. **Uniformisation des formats de date (ISO 8601)**
```php
public function index()
{
    try {
        $localEvents = Event::all()->map(function ($event) {
            return [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->date ? $event->date->toIso8601String() : null,
                'type' => 'event'
            ];
        });

        $assignments = \App\Models\Assignment::whereNotNull('duedate')
            ->get()
            ->map(function ($assignment) {
                return [
                    'id' => $assignment->id,
                    'title' => $assignment->name,
                    'date' => $assignment->duedate->toIso8601String(),
                    'course_id' => $assignment->course_id, // Pour le filtrage par cours
                    'type' => 'assignment'
                ];
            });

        $allEvents = $localEvents->concat($assignments)->values();

        \Illuminate\Support\Facades\Log::info('EventController index: Sent ' . $allEvents->count() . ' events.');

        return response()->json($allEvents);
    } catch (\Exception $e) {
        \Illuminate\Support\Facades\Log::error('EventController index error: ' . $e->getMessage());
        return response()->json([], 500);
    }
}
```

2. **Correction de la méthode store**
- Suppression du code dupliqué qui causait une erreur de syntaxe
- Retour propre d'une réponse JSON avec code 201

```php
public function store(Request $request)
{
    $validatedData = $request->validate([
        'title' => 'required|string|max:255',
        'date' => 'required|date',
        'type' => 'required|in:utilisateur,cours,categorie,site',
        'course_id' => 'nullable|exists:courses,id',
        'category_id' => 'nullable|exists:categories,id',
    ]);

    $event = Event::create([
        'title' => $validatedData['title'],
        'date' => $validatedData['date'],
        'type' => $validatedData['type'],
        'course_id' => $validatedData['type'] === 'cours' ? $request->course_id : null,
        'category_id' => $validatedData['type'] === 'categorie' ? $request->category_id : null,
    ]);

    return response()->json($event, 201);
}
```

#### Fichier : `resources/views/dashboard.blade.php`
**Corrections JavaScript critiques :**

1. **Correction de la directive Blade** (Problème principal !)
```blade
@push('scripts')  <!-- Au lieu de @section('script') -->
<script>
// Code...
</script>
@endpush  <!-- Au lieu de @endsection -->
```

2. **Ajout de credentials et headers pour l'authentification**
```javascript
async function fetchEvents() {
    try {
        const response = await fetch('/events', {
            method: 'GET',
            credentials: 'same-origin', // Transmet les cookies de session
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        console.log('Response status:', response.status);
        if (!response.ok) {
            const errorText = await response.text();
            console.error('Error response:', errorText);
            throw new Error('Network response was not ok: ' + response.status);
        }
        state.allEvents = await response.json();
        console.log('Events reçus:', state.allEvents);
        filterEvents();
    } catch (error) {
        console.error('Failed to fetch events:', error);
        showNotification("Erreur lors du chargement des événements.", 'error');
    }
}
```

3. **Ajout du système de filtrage par cours**
```javascript
let state = {
    date: new Date(),
    events: [],
    allEvents: [], // Garde tous les événements
    selectedCourse: 'all' // Filtre de cours actif
};

function filterEvents() {
    if (state.selectedCourse === 'all') {
        state.events = state.allEvents;
    } else {
        state.events = state.allEvents.filter(e => 
            e.course_id == state.selectedCourse || e.type === 'event'
        );
    }
    console.log('Events filtrés:', state.events);
    renderCalendar();
}

// Écouteur pour le filtre de cours
courseCategorySelect.addEventListener('change', function() {
    state.selectedCourse = this.value;
    console.log('Filtre cours changé:', state.selectedCourse);
    filterEvents();
});
```

4. **Amélioration de la soumission du formulaire**
```javascript
eventForm.addEventListener('submit', async function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    try {
        const response = await fetch('/events', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: { 
                'X-CSRF-TOKEN': formData.get('_token'),
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        console.log('Create response status:', response.status);
        if (!response.ok) {
             const errorText = await response.text();
             console.error('Server error response:', errorText);
             throw new Error('Server responded with ' + response.status + ': ' + errorText);
        }
        const result = await response.json();
        console.log('Event created:', result);
        showNotification('Événement créé avec succès !');
        toggleModal(false);
        fetchEvents();
    } catch (error) {
        console.error('Failed to submit event:', error);
        showNotification("Erreur lors de la création de l'événement.", 'error');
    }
});
```

---

## Résumé des fichiers modifiés

### Backend
1. **`routes/web.php`** - Ajout de la logique de filtrage et tri pour les assignments
2. **`app/Models/Event.php`** - Ajout du cast `datetime` pour l'attribut `date`
3. **`app/Http/Controllers/EventController.php`** - Uniformisation des formats de date et correction de la méthode `store`

### Frontend
4. **`resources/views/dashboard.blade.php`** - Corrections majeures :
   - Directive Blade `@push('scripts')` au lieu de `@section('script')`
   - Ajout de `credentials: 'same-origin'` dans tous les appels `fetch`
   - Implémentation du filtrage par cours
   - Ajout de logs de débogage complets
   - Gestion correcte des erreurs avec affichage détaillé

---

## Tests de validation

### Vérification de l'API
```bash
php artisan tinker --execute="echo 'Events: ' . \App\Models\Event::count() . ', Assignments with duedate: ' . \App\Models\Assignment::whereNotNull('duedate')->count();"
# Résultat : Events: 0, Assignments with duedate: 7

php artisan route:list --path=events
# Résultat : 3 routes correctement enregistrées
```

### Console de débogage (F12)
Logs attendus dans la console après chargement :
1. `Dashboard script loaded`
2. `DOM loaded`
3. `Response status: 200`
4. `Events reçus: [Array(7)]`
5. `Events filtrés: [Array(7)]`

---

## Fonctionnalités maintenant opérationnelles

### ✅ Chronologie des activités
- Affichage dynamique des 5 prochains devoirs
- Filtrage par échéance (Toutes, En retard, 7 jours, 30 jours)
- Tri par date ou par cours
- Indicateurs visuels (rouge pour retard, bleu pour à venir)

### ✅ Calendrier des événements
- Affichage des assignments avec leurs dates d'échéance
- Affichage des événements personnalisés
- Navigation par mois (précédent/suivant)
- Mise en surbrillance du jour actuel
- Filtrage par cours fonctionnel

### ✅ Modal "Nouvel événement"
- Création d'événements personnalisés
- Validation des données côté serveur
- Types d'événements : utilisateur, cours, catégorie, site
- Champs conditionnels (cours/catégorie) selon le type
- Rechargement automatique du calendrier après création
- Notifications de succès/erreur

---

## Points d'attention pour la maintenance

### Sessions et authentification
Les routes `/events` sont protégées par le middleware `auth`. Tous les appels AJAX doivent inclure :
```javascript
credentials: 'same-origin',
headers: {
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest'
}
```

### Format de date
Toujours utiliser `toIso8601String()` côté serveur pour garantir la compatibilité avec JavaScript :
```php
'date' => $event->date->toIso8601String() // Format: 2026-01-19T23:00:00+00:00
```

### Débogage
Les logs serveur sont accessibles dans `storage/logs/laravel.log` :
```php
\Illuminate\Support\Facades\Log::info('EventController index: Sent ' . $allEvents->count() . ' events.');
```

---

## Date de dernière mise à jour
**19 janvier 2026** - Tableau de bord entièrement fonctionnel
