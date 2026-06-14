# Tests securite multi-direction

## Donnees de test

Creer :

- Direction A
- Direction B
- Superadmin
- Admin A rattache a Direction A
- Admin B rattache a Direction B
- Personnel A rattache a Direction A
- Utilisateur A rattache a Direction A

## 1. Auth

- Nouvelle installation : aucune direction n'est creee automatiquement.
- Superadmin peut se connecter.
- Superadmin a `direction_id = NULL`.
- Admin historique peut encore se connecter apres backfill.
- Admin A peut se connecter.
- Admin B peut se connecter.
- Personnel peut se connecter sans droit admin.
- Direction inactive bloque les comptes rattaches.
- Superadmin reste autorise meme sans `direction_id`.
- Admin/personnel/utilisateur sans `direction_id` recoivent une erreur claire et ne se connectent pas.

## 2. Frontend

- Superadmin est redirige vers `/superadmin`.
- Dashboard superadmin affiche 0 direction si aucune direction n'existe.
- Superadmin peut modifier son propre profil sans choisir de direction.
- Admin est redirige vers `/tableau`.
- Admin ne peut pas ouvrir `/superadmin`.
- Personnel/utilisateur ne peuvent pas ouvrir `/superadmin`.
- Les pages existantes admin continuent a fonctionner.

## 3. Profils

- Admin A voit seulement les profils de Direction A.
- Admin B ne voit pas les profils de Direction A.
- Admin A ne peut pas modifier un profil Direction B.
- Admin A ne peut pas supprimer un profil Direction B.
- Admin A ne peut pas reinitialiser le mot de passe d'un profil Direction B.
- Superadmin voit les profils globaux via `/api/superadmin/profils`.

## 4. Activites

- Admin A cree une activite A.
- L'activite A recoit automatiquement `direction_id = Direction A`.
- Admin B ne voit pas l'activite A.
- Admin B ne peut pas modifier l'activite A.
- Admin B ne peut pas supprimer l'activite A.
- La recherche `/api/activites/search/{keyword}` est filtree par direction.
- Les statistiques admin ne montrent que la direction courante.

## 5. Images

- Un utilisateur peut voir sa propre image.
- Admin A peut voir l'image d'un profil Direction A.
- Admin B ne peut pas voir l'image d'un profil Direction A.
- Admin B ne peut pas uploader une image sur un profil Direction A.

## 6. API forcee

Avec Postman ou Insomnia :

- Admin A envoie `direction_id` de Direction B dans `POST /api/profils`.
- Le backend ignore/refuse ce `direction_id`.
- Admin A tente `PUT /api/profils/{id}` sur un profil Direction B.
- Le backend retourne 403 ou 404.
- Admin A tente `DELETE /api/profils/{id}` sur un profil Direction B.
- Le backend retourne 403 ou 404.
- Admin A tente `POST /api/activites` avec un `profil_id` Direction B.
- Le backend retourne 422, 403 ou 404.

## 7. Superadmin

- `/api/superadmin/directions` retourne uniquement pour superadmin.
- `/api/superadmin/stats` retourne uniquement pour superadmin.
- Admin classique recoit 403 sur toutes les routes `/api/superadmin/*`.
- Superadmin peut creer une direction.
- `/superadmin/directions` affiche un etat vide si aucune direction n'existe.
- `/superadmin/admins` affiche un message demandant de creer une direction si aucune direction n'existe.
- Superadmin peut creer un admin dans une direction.
- Superadmin ne peut pas creer un admin sans direction.
- Superadmin reste sans direction apres modification de son profil.
