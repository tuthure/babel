# Bibliothèque de Babel — API & Back-Office (`babel-api`)

Serveur Laravel 13 implémentant le **contrat d'API v1.1.0** de la Bibliothèque de Babel :
- **Porte réseau (`/api/v1/…`)** : identité, lecture de pages, recherches déterministes (normalisation F3), collections publiques, pages populaires, textes bannis (protégés par jeton réseau).
- **Porte application (`/api/v1/app/…`)** : authentification Sanctum, profil, marque-pages, collections, annotations, votes, liens courts, signalements, export/import de compte et recherche réseau temps réel (Reverb + file d'attente).
- **Back-office Filament (`/admin`)** : gestion des bibliothèques du réseau, signalements, textes bannis, utilisateurs et réglages.

## Prérequis

- PHP 8.3+ (testé sous PHP 8.5) avec les extensions `gmp`, `mbstring`, `pdo_sqlite`, `sqlite3`, `openssl`, `curl`
- Composer
- SQLite (configuré par défaut)

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan babel:cle
php artisan migrate:fresh --seed
```

> Pour connecter la bibliothèque au réseau Babel, renseignez `BABEL_IDENTIFIANT`, `BABEL_NOM`, `BABEL_SECRET_ANNONCE` et `BABEL_JETON_RESEAU` dans `.env`.

## Lancement en développement

```bash
# Serveur HTTP API & Back-office (/admin)
php artisan serve

# File d'attente pour les recherches réseau (V15)
php artisan queue:work

# Planificateur (annonce annuaire toutes les 5 min + relevé des textes bannis)
php artisan schedule:work

# Optionnel : serveur WebSocket temps réel (si BROADCAST_CONNECTION=reverb dans .env)
php artisan reverb:start
```

### Accès Back-office (`/admin`)

Comptes initialisés par `DatabaseSeeder` :
- **Administrateur** : `admin@babel.test` / `password`
- **Membre de démonstration** : `membre@babel.test` / `password`

## Commandes réseau utiles

- `php artisan babel:verifier` : contrôle la clé `BABEL_KEY` et le moteur Babel.
- `php artisan babel:annoncer` : annonce l'URL publique (ou le tunnel ngrok actif) auprès de l'annuaire et synchronise les pairs.
- `php artisan babel:relever-bannis` : relève les textes bannis publiés par les pairs en ligne (`statut = propose`).

## Tests et qualité de code

```bash
php artisan test
vendor/bin/pint --test
```

Une collection Bruno de test est également disponible dans le dossier `bruno/`.
