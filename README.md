# lab-home — accueil de lab.sterenna.fr

Page d'accueil du Lab (`~/lab` sur OVH, racine de https://lab.sterenna.fr/), reprise telle qu'elle était en ligne
le 2026-12-17 (hub « BZH Chronicles • Lab », classement, CIG, Module X) avec **une grille générée automatiquement**.

## Comment la liste se fait

`index.php` scanne les sous-dossiers de son propre dossier à chaque visite :

- un dossier qui contient un `index.html`/`index.htm`/`index.php` devient une carte ; sans index (`shared/`), il est ignoré ;
- titre = `<title>` de l'index, description = `<meta name="description">`, sinon premier paragraphe du `README` ;
- les dossiers `*-preview`, `*-beta`, `*-test` vont dans la section **Préversions** ;
- un dossier ajouté par un autre dépôt (quiz, PG, secret-ui…) apparaît donc tout seul, sans toucher à ce dépôt ;
- `?format=json` renvoie la même liste en JSON.

`lab-catalog.json` corrige sans toucher au code : `hidden` (masquer), `folders.<dossier>` (title, description, emoji,
visual, order, preview) et `links` (projets hébergés ailleurs, par ex. sur nitro.sterenna.fr). `secret-ui` y est masqué.

Toutes les cartes restent `locked` : `shared/lab_auth.js` (hors de ce dépôt) les déverrouille après connexion.

## Essayer sans rien écrire sur le serveur

```powershell
.\tools\preview.ps1 -Json                 # liste
.\tools\preview.ps1 -Out page.html        # page rendue
```

Le script envoie `index.php` au `php` d'OVH par SSH (entrée standard) : le dossier réel est lu, rien n'est écrit.

## Déploiement

`.github/workflows/deploy-ovh.yml` ne pousse que les fichiers de la racine du Lab (pas de `--delete`, aucun sous-dossier).
Il faut un dépôt **public** (secrets d'organisation, voir la mémoire « déploiement OVH »). Après le premier déploiement,
l'ancien `index.html` du serveur reste en repli ; `.htaccess` donne la priorité à `index.php`.

## Hors de ce dépôt

`shared/` (supabaseClient, economy, lab_auth…, 21 Mo) et tous les sous-dossiers ; `login.html` & co. sont ici car ils sont
à la racine du Lab. `.live-sha256.txt` = empreintes des fichiers repris du serveur (non versionné).
