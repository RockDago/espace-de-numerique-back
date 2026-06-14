# Implementation multi-direction ETN

Date de modification : 2026-05-23

## Architecture actuelle conservee

- Frontend Next.js App Router avec export statique.
- Auth frontend par JWT stocke dans `localStorage`.
- API REST PHP sans framework.
- Routing manuel via `backend/public/index.php`.
- Connexion database via PDO dans `backend/src/core/Database.php`.
- Table utilisateurs conservee : `profils`.
- Table metier conservee : `activites`.

## Architecture cible ajoutee

- Une table `directions` contient les directions.
- `profils.direction_id` rattache les comptes aux directions.
- `activites.direction_id` rattache les activites aux directions.
- `superadmin` a un `direction_id` nullable et utilise les routes `/api/superadmin/*`.
- `admin`, `personnel` et `utilisateur` doivent avoir une direction.
- Les anciennes valeurs de roles restent compatibles via normalisation :
  - `Administrateur` -> `admin`
  - `Simple utilisateur` -> `utilisateur`
  - `Personnel` -> `personnel`
  - `superadmin` -> `superadmin`

## Fichiers backend crees

- `backend/bin/console`
- `backend/database/migrations/*`
- `backend/database/seeders/DefaultSeeder.php`
- `backend/src/core/Roles.php`
- `backend/src/core/Schema.php`
- `backend/src/core/Migration.php`
- `backend/src/middlewares/RoleMiddleware.php`
- `backend/src/middlewares/DirectionScopeMiddleware.php`
- `backend/src/models/Direction.php`
- `backend/src/models/AuditLog.php`
- `backend/src/controllers/DirectionController.php`
- `backend/src/controllers/SuperAdminController.php`
- `backend/docs/security-multidirection-tests.md`

## Fichiers backend modifies

- `backend/public/index.php`
- `backend/src/controllers/AuthController.php`
- `backend/src/controllers/UtilisateurController.php`
- `backend/src/controllers/ActiviteController.php`
- `backend/src/middlewares/AuthMiddleware.php`
- `backend/src/models/User.php`
- `backend/src/models/Activite.php`
- `backend/etn_database.sql`

## Fichiers frontend crees

- `etn-frontend/lib/roles.ts`
- `etn-frontend/services/superadmin.services.ts`
- `etn-frontend/hooks/queries/useSuperadminQueries.ts`
- `etn-frontend/hooks/mutations/useSuperadminMutations.ts`
- `etn-frontend/features/superadmin/pages/SuperAdminPages.tsx`
- `etn-frontend/app/superadmin/page.tsx`
- `etn-frontend/app/superadmin/directions/page.tsx`
- `etn-frontend/app/superadmin/admins/page.tsx`
- `etn-frontend/app/superadmin/utilisateurs/page.tsx`
- `etn-frontend/app/superadmin/activites/page.tsx`
- `etn-frontend/app/superadmin/statistiques/page.tsx`

## Fichiers frontend modifies

- `etn-frontend/api/axios.ts`
- `etn-frontend/services/auth.services.ts`
- `etn-frontend/services/utilisateur.services.ts`
- `etn-frontend/services/activiter.services.ts`
- `etn-frontend/hooks/queryKeys.ts`
- `etn-frontend/components/layout/PageShell.tsx`
- `etn-frontend/components/layout/Navbar.tsx`
- `etn-frontend/features/auth/pages/AuthPageClient.tsx`
- `etn-frontend/features/dashboard/pages/DashboardPage.tsx`
- `etn-frontend/features/activities/pages/ActivitiesPage.tsx`
- `etn-frontend/features/profile/pages/ProfilePage.tsx`
- `etn-frontend/features/users/pages/UsersPage.tsx`

## Strategie de migration

1. Sauvegarder la base reelle.
2. Executer `php backend/bin/console status`.
3. Executer `php backend/bin/console migrate`.
4. Executer `php backend/bin/console seed` si le superadmin initial n'est pas encore present.
5. Creer les directions depuis l'interface superadmin.
6. Verifier que tous les profils hors superadmin ont `direction_id`.
7. Verifier que toutes les activites ont `direction_id`.

Les migrations sont idempotentes autant que possible : elles verifient l'existence des colonnes et index avant modification.

## Suppression de la Direction par defaut

- Aucune direction n'est creee automatiquement lors de `php backend/bin/console seed`.
- Le seeder cree uniquement le compte superadmin initial, avec `direction_id = NULL`.
- Les directions doivent etre creees depuis l'interface `/superadmin/directions`.
- Les comptes `admin`, `personnel` et `utilisateur` doivent toujours etre rattaches a une direction.
- Le superadmin reste global et ne doit pas etre rattache a une direction.
- La migration `2026_05_23_000007_remove_default_direction_seed.php` supprime uniquement les anciennes directions `DIRECTION_DEFAUT` ou `DIRECTION_PRINCIPALE` si elles sont vides.
- Si une ancienne direction par defaut contient encore des profils, activites ou autres donnees liees, elle est conservee. Il faut migrer ces donnees vers une direction reelle ou les detacher manuellement avant suppression.
- Ne pas supprimer manuellement une ancienne direction par defaut sans verifier toutes les tables qui possedent une colonne `direction_id`.

## Strategie de rollback

- Rollback applicatif : restaurer le code precedent depuis sauvegarde projet.
- Rollback database recommande : restaurer le dump SQL complet effectue avant migration.
- Rollback partiel : `php backend/bin/console rollback` annule le dernier batch, mais ne supprime pas volontairement le superadmin seed pour eviter de verrouiller l'administration.

## Compte superadmin initial

- Matricule : `999999`
- Mot de passe temporaire : `ChangeMe123!`
- Action obligatoire : changer ce mot de passe immediatement apres la premiere connexion.

## Commandes

```bash
php backend/bin/console status
php backend/bin/console migrate
php backend/bin/console seed
php backend/bin/console rollback
```

## Checklist de tests

- Login admin historique.
- Login superadmin.
- Nouvelle installation sans direction automatique.
- Dashboard superadmin affiche 0 direction au depart.
- Creation direction.
- Creation admin par direction.
- Admin A ne voit pas direction B.
- Activites filtrees par direction.
- Images de profil bloquees hors direction.
- Direction inactive bloque les comptes rattaches.
- Superadmin reste autorise si une direction est inactive.
