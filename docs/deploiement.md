# Guide de déploiement ColLyc

Ce document décrit comment mettre en production les trois composants de ColLyc :

1. **API** — Laravel (`backend/`)
2. **Frontend web** — Vue 3 + Vite (`frontend/`)
3. **Application mobile** — Expo / React Native (`mobile/`)

## Prérequis serveur

- PHP 8.4 avec les extensions habituelles (`pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `dom`, `xml`, `zip`, `gd` ou `imagick` pour les PDF)
- Composer 2
- MySQL 8 (ou MariaDB 10.6+) pour la production — SQLite convient au développement local
- Node.js 20+ et npm
- Un serveur web (Nginx ou Apache) pointant sur `backend/public`
- Redis conseillé pour le cache et les files d'attente (facultatif mais recommandé)

## 1. API Laravel

### Installation

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

### Variables d'environnement essentielles

```dotenv
APP_NAME=ColLyc
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.exemple.bj

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=collyc
DB_USERNAME=collyc
DB_PASSWORD=***

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

# Notifications
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=***
MAIL_FROM_ADDRESS=no-reply@exemple.bj

# SMS (selon le fournisseur retenu)
SMS_...
```

> Les comptes plateforme et les jetons API reposent sur Laravel Sanctum. Aucune clé supplémentaire n'est requise.

### Base de données

```bash
php artisan migrate --force
# Première installation uniquement : données de référence (matières, coefficients, etc.)
php artisan db:seed --force
```

### Mise en cache de la configuration

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Files d'attente

Les notifications (SMS / e-mail) sont envoyées en file d'attente. En production, faites tourner un worker supervisé :

```bash
php artisan queue:work --tries=3 --timeout=90
```

Sous systemd / supervisor, ajoutez `php artisan queue:restart` au déploiement pour recharger les workers.

### Tâches planifiées

Le scheduler Laravel (alertes IA, rappels, nettoyages) doit être déclenché chaque minute :

```cron
* * * * * cd /var/www/collyc/backend && php artisan schedule:run >> /dev/null 2>&1
```

### Permission des dossiers

```bash
php artisan storage:link
chmod -R 775 storage bootstrap/cache
```

### Nginx (exemple)

```nginx
server {
    listen 443 ssl;
    server_name api.exemple.bj;
    root /var/www/collyc/backend/public;

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

## 2. Frontend web

Le frontend est une application Vue 3 construite par Vite. L'API consommée est configurable ; construisez l'application puis servez le dossier `dist/`.

```bash
cd frontend
npm ci
npm run build
```

Servez `frontend/dist` via Nginx. Assurez-vous que l'URL de l'API utilisée par le frontend correspond à `APP_URL` ci-dessus (voir `frontend/src/services/api.js`).

Exemple Nginx :

```nginx
server {
    listen 443 ssl;
    server_name app.exemple.bj;
    root /var/www/collyc/frontend/dist;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }

    location /api {
        proxy_pass https://api.exemple.bj;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

## 2. Application mobile (Expo)

L'application mobile consomme la même API. Elle n'a besoin que d'une URL d'API.

### Configuration

Définissez l'URL de l'API dans un fichier `.env` (ou `.env.production`) :

```dotenv
EXPO_PUBLIC_API_URL=https://api.exemple.bj/api/v1
```

En développement, si la variable est absente, l'application déduit l'adresse de l'hôte du bundler Expo et utilise le port `8000`. En production, `EXPO_PUBLIC_API_URL` est donc **obligatoire**.

Variables et contexte : voir `mobile/src/lib/api.ts`.

### Build et distribution (EAS)

```bash
cd mobile
npx expo install --fix
npx eas-cli@latest build --platform android --profile production
npx eas-cli@latest build --platform ios --profile production
```

- Android : build **AAB** pour le Play Store.
- iOS : build **IPA** pour l'App Store.
- Over-the-air : `npx eas-cli@latest update --branch production`.

### Rappels

- Les dossiers natifs `ios/` et `android/` sont générés (Continuous Native Generation). Ne pas les éditer à la main.
- Après ajout d'une librairie native, un development build est nécessaire (`npx expo run:android` / `run:ios` ou `eas build --profile development`).
- Vérifier avant livraison : `npx tsc --noEmit`, `npx expo lint`, `npx expo-doctor`.

## 2 bis. Variables partagées

| Variable | Composant | Rôle |
|---|---|---|
| `APP_URL` | API | URL publique de l'API |
| `DB_*` | API | Connexion base de données |
| `MAIL_*` | API | Envoi des e-mails (codes, notifications) |
| `SMS_*` | API | Envoi des SMS |
| `QUEUE_CONNECTION` | API | Transport des files d'attente |
| `EXPO_PUBLIC_API_URL` | Mobile | URL de l'API vue par l'application |

## 3. Ordre de déploiement conseillé

1. Migrer l'API (`php artisan migrate --force`), vider/regénérer les caches.
2. Redémarrer les workers de file d'attente.
3. Déployer le frontend (`npm run build`) puis publier le dossier `dist/`.
4. Construire et publier l'application mobile (EAS).
5. Vérifier les parcours critiques : connexion, changement de mot de passe à la première connexion, annonces, notifications, bulletins.

## 4. Vérifications post-déploiement

- `GET https://api.exemple.bj/api/v1/...` répond correctement (CORS inclus).
- Connexion d'un parent sans enfant : le message de rattachement s'affiche.
- Un compte avec `doit_changer_mot_de_passe = true` est bien redirigé vers l'écran de changement.
- Les compteurs de non-lus (annonces, notifications) se rafraîchissent.

## 5. Exploitation en production (sans Docker)

La cible recommandée est une VM Linux classique : **Nginx + PHP-FPM + MySQL/MariaDB**,
avec Redis facultatif. Aucun conteneur n'est nécessaire.

### 5.1 Variables d'environnement

1. Copier le modèle fourni : `cp backend/.env.production.example backend/.env`
2. Renseigner au minimum `APP_KEY` (`php artisan key:generate`), les accès `DB_*`,
   `MAIL_*`, les passerelles `SMS_*` et `CORS_ALLOWED_ORIGINS` (URL exacte du frontend web).
3. Vérifier que `APP_DEBUG=false` et `APP_ENV=production`.

### 5.2 Service systemd pour la file d'attente

Les SMS/e-mails (codes, notifications, campagnes) sont traités par un worker. Créer
`/etc/systemd/system/collyc-worker.service` :

```ini
[Unit]
Description=ColLyc queue worker
After=network.target mysql.service redis-server.service

[Service]
User=www-data
Group=www-data
Restart=always
RestartSec=5
WorkingDirectory=/var/www/collyc/backend
ExecStart=/usr/bin/php artisan queue:work --sleep=1 --tries=3 --timeout=120

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl enable --now collyc-worker
# Après chaque déploiement :
php artisan queue:restart
```

### 5.3 Tâches planifiées (cron)

```cron
* * * * * cd /var/www/collyc/backend && php artisan schedule:run >> /dev/null 2>&1
```

### 5.4 HTTPS (Let's Encrypt)

```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d api.exemple.bj -d app.exemple.bj
```

Forcer HTTPS et renouveler automatiquement (`certbot renew` est planifié par le paquet).

### 5.5 Sauvegardes

Sauvegarder la base et les fichiers téléversés, avec rétention :

```bash
# Dump quotidien de la base
mysqldump --single-transaction -u collyc -p collyc | gzip > /backups/collyc-$(date +%F).sql.gz
# Fichiers (bulletins, images)
rsync -a /var/www/collyc/backend/storage/app/ /backups/storage/
```

```cron
30 2 * * * /usr/local/bin/backup-collyc.sh >> /var/log/collyc-backup.log 2>&1
```

### 5.6 Droits et permissions

```bash
sudo chown -R www-data:www-data /var/www/collyc/backend/storage /var/www/collyc/backend/bootstrap/cache
sudo find /var/www/collyc/backend/storage -type d -exec chmod 775 {} \;
```

### 5.7 Mise à jour de l'application

```bash
git pull --ff-only
cd backend && composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache
php artisan queue:restart
cd ../frontend && npm ci && npm run build   # puis publier dist/
```

### 5.8 Intégration continue

`.github/workflows/ci.yml` exécute à chaque push/PR : PHPUnit (backend sur MySQL),
Vitest + build (frontend), `tsc` + `expo lint` (mobile).

