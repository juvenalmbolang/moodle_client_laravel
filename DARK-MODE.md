# Implémentation du Mode Sombre (Dark Mode)

Ce document récapitule les travaux effectués le 15 Janvier 2026 pour intégrer un système de mode sombre complet (Clair / Sombre / Auto) dans le projet Laravel/Tailwind.

**Total des fichiers modifiés : 12**

## 1. Configuration & Initialisation

### `tailwind.config.js`
- **Changement** : Activation de la propriété `darkMode: 'class'`.
- **Ajout** : Extension du thème avec des couleurs spécifiques (`dark-bg`, `dark-text`, `dark-card`) si nécessaire, bien que nous ayons principalement utilisé les palettes standard (`gray-800`, `gray-900`, etc.).

### `resources/views/layouts/app.blade.php`
- **Script Anti-FOUC** : Ajout d'un script blocking JS (IIFE) dans la section `<head>` pour lire le `localStorage` ou la préférence système (`window.matchMedia`) et appliquer la classe `dark` immédiatement avant le rendu.
- **Body** : Ajout des classes de base `dark:bg-slate-950 dark:text-gray-100`.

## 2. Nouveaux Composants & Navigation

### `resources/views/components/dark-mode-toggle.blade.php` (Nouveau)
- **Fonctionnalité** : Bouton dropdown permettant de choisir le thème.
- **Logique** : Utilise Alpine.js pour :
  - Lire/Écrire dans le `localStorage`.
  - Basculer la classe `dark` sur `html`.
  - Gérer l'état "Auto" en écoutant les préférences système.
- **UI** : Intégration dans le composant `x-dropdown` existant.

### `resources/views/layouts/navigation.blade.php`
- **Intégration** : Ajout de `<x-dark-mode-toggle />` à l'extrême droite de la barre de navigation.
- **Styles** : Adaptation de la navbar (fond blanc/90 vs `dark:bg-gray-800/90`, bordures `dark:border-gray-700`).
- **Responsive** : Adaptation du menu hamburger et des liens mobiles.

## 3. Mise à jour du Design System (Composants Blade)

Les composants atomiques ont été mis à jour pour supporter les variantes `dark:` :

- **`resources/views/components/dropdown.blade.php`** : Le contenu des dropdowns passe en `dark:bg-gray-800`.
- **`resources/views/components/dropdown-link.blade.php`** : Textes clairs (`text-gray-300`) et surols sombres (`hover:bg-gray-700`).
- **`resources/views/components/nav-link.blade.php`** : Gestion des états actifs/inactifs en mode sombre.
- **`resources/views/components/responsive-nav-link.blade.php`** : Adaptation pour le menu mobile.
- **`resources/views/components/course.blade.php`** : Cartes de cours (fond `dark:bg-gray-800`, bordures, textes).

## 4. Adaptation des Vues (Pages)

### `resources/views/dashboard.blade.php`
- **Structure** : Fond global `dark:bg-gray-900`.
- **Cartes** : Conteneurs blancs passés en `dark:bg-gray-800` avec bordures subtiles (`dark:border-gray-700`).
- **Calendrier JS** : Réécriture de la fonction `renderCalendar()` pour injecter dynamiquement des classes Tailwind compatibles dark mode (`dark:text-indigo-400`, `dark:bg-indigo-900`, etc.).
- **Modales** : Fond et champs de formulaire (`dark:bg-gray-700`, `dark:text-gray-200`).

### `resources/views/assignments/index.blade.php`
- **Tableaux** : Alternance de couleurs compatible dark mode.
- **Badges** : Statuts (Succès/Attention) avec des fonds plus transparents et textes plus clairs pour la lisibilité sur fond sombre.
- **Onglets** : Navigation tabulée adaptée.

### `resources/views/courses/index.blade.php`
- **Recherche** : Champ input sombre (`dark:bg-gray-700`, `text-white`).
- **Empty States** : Icônes et textes explicatifs adaptés.
- **Grilles** : Affichage cohérent des cartes de cours.

## 5. Résumé de la Logique JS (Alpine & Vanilla)

1. **Initialisation (`app.blade.php`)** :
   ```javascript
   const savedOnly = localStorage.getItem('theme');
   const sys = window.matchMedia('(prefers-color-scheme: dark)').matches;
   if (savedOnly === 'dark' || (!savedOnly && sys)) document.documentElement.classList.add('dark');
   ```

2. **Changement (`dark-mode-toggle.blade.php`)** :
   - **Mode 'dark'** : Force la classe `dark`, enregistre 'dark'.
   - **Mode 'light'** : Retire la classe `dark`, enregistre 'light'.
   - **Mode 'auto'** : Supprime la clé du storage, applique la préférence système en temps réel.
