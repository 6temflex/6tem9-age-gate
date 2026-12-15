# Règles Agent — 6tem9 Age Gate

Consulter également `GEMINI.md` pour l'architecture, les contraintes techniques et le journal des évolutions récentes.

## Règles obligatoires

1. **Suivi des Modifications (`changelog.md`) :**
   - À chaque modification effectuée dans le dépôt, ajouter en haut de `changelog.md` (sous la date `YYYY-MM-DD`) un descriptif concis en **2 à 3 lignes maximum** des changements réalisés.

2. **Relais de Contexte Multi-Postes (`GEMINI.md`) :**
   - Avant de clôturer une tâche ou en fin de session, mettre à jour la section `## Journal des évolutions récentes` dans `GEMINI.md` (date, fichiers modifiés, résumé fonctionnel et points en attente / prochaines étapes) afin qu'un autre ordinateur dispose immédiatement du contexte exact après un `git pull`.
   - Ne conserver dans cette section que les **2 à 3 dernières sessions** (supprimer les plus anciennes au fur et à mesure) pour ne pas alourdir le contexte ; l'historique complet reste dans `changelog.md`.
