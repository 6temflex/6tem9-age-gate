# Contexte du projet : 6tem9 Age Gate

Plugin WordPress léger, autonome et générique (mono-fichier `6tem9-age-gate.php`) destiné à un réseau WordPress Multisite (`6temflex` / `6tem9`).

## Architecture et contraintes strictes
- **Mono-fichier** : conserver toute la logique dans `6tem9-age-gate.php` (pas de build NPM/Webpack ni de dépendances externes) pour un déploiement direct par SFTP/Git.
- **Classe unique** : `SixTem9_Age_Gate`, option stockée sous `sixtem9_age_gate_settings`.
- **Isolation CSS/JS** : tous les sélecteurs CSS doivent rester préfixés par `#st9-age-gate` et `.st9-` pour ne jamais impacter les thèmes clients. Le JS doit rester encapsulé dans une IIFE sans dépendance jQuery sur le front-end.
- **SEO** : ne jamais masquer le contenu du site en `display: none` ni utiliser de balise `<h1>` dans la modale.
- **Sécurité WordPress** : nettoyer toutes les entrées via `sanitize_settings()`, échapper les sorties (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`), et interpréter les shortcodes via `do_shortcode()`.
- **Conventions de code** : code abondamment commenté en français ; utiliser systématiquement `$this->` (en PHP) et `this.` (en JS si classe) pour accéder aux propriétés et méthodes.
- **Changelog obligatoire** : à chaque modification du projet, ajouter une entrée datée dans `changelog.md` résumant les changements en 2 à 3 lignes maximum.
