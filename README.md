# API Formule 1 — Gestion des Infractions (Symfony 7.4)

## Membres du groupe

- **Vincent**
- **Mattis Daquin** (`mattis.daquin@efrei.net`)

---

## Présentation

API REST publique **100 % JSON** développée sous **Symfony 7.4** avec **Doctrine ORM (MySQL)** et sécurisée par **JWT (`lexik/jwt-authentication-bundle`)**.
Elle permet de gérer les écuries, moteurs, pilotes (titulaires / réservistes) et le registre des infractions (amendes en euros et/ou pénalités en points) lors d'une saison de Formule 1, avec passage automatique d'un pilote en statut **`suspendu`** dès que sa licence tombe sous **1 point**.

---

## Prérequis

- **PHP >= 8.2** (avec extensions `pdo_mysql`, `openssl`, `ctype`, `iconv`)
- **Composer**
- **MySQL 8** (via WAMP64, Laragon, XAMPP ou Docker via le `compose.yaml` fourni)
- **Symfony CLI** (optionnel, `php -S` fonctionne aussi)

---

## Installation et lancement

### 1. Cloner le dépôt et installer les dépendances

```bash
git clone <url-du-depot>
cd <dossier-du-projet>
composer install
```

### 2. Configurer la base de données MySQL

Le fichier `.env` est préconfiguré pour un serveur MySQL local (type WAMP64) :

```env
DATABASE_URL="mysql://root:@127.0.0.1:3306/f1_infractions?serverVersion=8.0&charset=utf8mb4"
```

- Si vos identifiants MySQL diffèrent, créez un fichier `.env.local` à la racine et surchargez `DATABASE_URL`.
- Si vous préférez utiliser Docker pour MySQL 8 :
  ```bash
  docker compose up -d
  ```

### 3. Générer la paire de clés RSA pour JWT

```bash
php bin/console lexik:jwt:generate-keypair
```

> **Astuce Windows (WAMP64)** : si PHP affiche une erreur OpenSSL (`No such process`), définissez `OPENSSL_CONF` avant la commande (PowerShell) :
> ```powershell
> $env:OPENSSL_CONF = "C:\Program Files\Git\usr\ssl\openssl.cnf"
> php bin/console lexik:jwt:generate-keypair --overwrite
> ```

### 4. Créer la base de données, exécuter les migrations et charger les fixtures

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --no-interaction
```

Les fixtures créent automatiquement :
- **2 utilisateurs** (`admin` / `admin123` avec `ROLE_ADMIN`, et `user` / `user123` avec `ROLE_USER`)
- **4 marques de moteurs** (`Ferrari`, `Mercedes`, `Honda RBPT`, `Renault`)
- **5 écuries** (`Scuderia Ferrari`, `Red Bull Racing`, `Mercedes-AMG Petronas`, `McLaren F1 Team`, `Alpine F1 Team`)
- **15 pilotes** (**3 par écurie** : exactement **2 titulaires** + **1 réserviste**)
- **3 infractions initiales** pour tester immédiatement les filtres

### 5. Lancer le serveur local

Avec Symfony CLI :
```bash
symfony server:start
```

Ou directement avec PHP :
```bash
php -S 127.0.0.1:8000 -t public
```

L'API est alors accessible sur `http://127.0.0.1:8000`.
Une interface HTML de démonstration interactive est également disponible sur `http://127.0.0.1:8000/demo.html` pour tester toutes les routes, le JWT, les filtres et la suspension automatique en un clic.

---

## Authentification JWT

Toutes les routes `/api/*` nécessitent un header HTTP :

```http
Authorization: Bearer <votre_token_jwt>
```

### Comptes de test fournis par les fixtures

| Utilisateur | Mot de passe | Rôle | Droits |
|---|---|---|---|
| `admin` | `admin123` | `ROLE_ADMIN` | Toutes les routes + **infliger des infractions** (`POST /api/infractions`) + créer des utilisateurs (`POST /api/users`) |
| `user` | `user123` | `ROLE_USER` | Lecture et gestion écuries/pilotes, **interdit (403)** sur `POST /api/infractions` |

### Obtenir un token JWT — `POST /api/login_check`

```bash
curl -X POST http://127.0.0.1:8000/api/login_check \
  -H "Content-Type: application/json" \
  -d '{"username": "admin", "password": "admin123"}'
```

Réponse (`200 OK`) :
```json
{
  "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9..."
}
```

---

## Documentation des routes de l'API

| Méthode | Route | Rôle requis | Description |
|---|---|---|---|
| `POST` | `/api/login_check` | Public | Authentification JWT (`username`, `password`) |
| `GET` | `/api/teams` | Authentifié | Liste les écuries avec leur moteur et leurs pilotes |
| `GET` | `/api/teams/{id}` | Authentifié | Détail d'une écurie (`id` entier uniquement) |
| `PUT` / `PATCH` | `/api/teams/{id}/drivers` | Authentifié | Modifier les pilotes d'une écurie (max 3 pilotes, max 2 titulaires) |
| `GET` | `/api/drivers/starters` | Authentifié | Liste uniquement les pilotes **titulaires** de la saison avec leur écurie associée |
| `POST` | `/api/infractions` | **`ROLE_ADMIN`** | Infliger une amende et/ou une pénalité à une écurie OU un pilote (suspension auto si `< 1` pt) |
| `GET` | `/api/infractions` | Authentifié | Liste toutes les infractions avec filtres `?teamId=`, `?driverId=`, `?date=YYYY-MM-DD` |
| `POST` | `/api/users` | **`ROLE_ADMIN`** | Créer un utilisateur (`username`, `password`, `isAdmin`) |

### Exemples d'appels

#### 1. Lister les pilotes titulaires avec leur écurie
```bash
curl -H "Authorization: Bearer <TOKEN>" \
  http://127.0.0.1:8000/api/drivers/starters
```

#### 2. Modifier les pilotes d'une écurie (ex: échanger un titulaire et le réserviste)
```bash
curl -X PUT http://127.0.0.1:8000/api/teams/1/drivers \
  -H "Authorization: Bearer <TOKEN>" \
  -H "Content-Type: application/json" \
  -d '{
    "drivers": [
      { "id": 1, "role": "titulaire" },
      { "id": 2, "role": "reserviste" },
      { "id": 3, "role": "titulaire" }
    ]
  }'
```

#### 3. Infliger une amende et/ou une pénalité (`ROLE_ADMIN` uniquement)

Sur un pilote (déduit les points sur la licence et passe automatiquement en statut `suspendu` si `< 1` point) :
```bash
curl -X POST http://127.0.0.1:8000/api/infractions \
  -H "Authorization: Bearer <TOKEN_ADMIN>" \
  -H "Content-Type: application/json" \
  -d '{
    "raceName": "Grand Prix de Silverstone",
    "description": "Collision évitable au virage 9",
    "infractionDate": "2026-07-05 15:30:00",
    "penaltyPoints": 3,
    "fineAmount": 15000,
    "driverId": 1
  }'
```

Sur une écurie :
```bash
curl -X POST http://127.0.0.1:8000/api/infractions \
  -H "Authorization: Bearer <TOKEN_ADMIN>" \
  -H "Content-Type: application/json" \
  -d '{
    "raceName": "Grand Prix de Silverstone",
    "description": "Relâchement dangereux dans les stands",
    "fineAmount": 25000,
    "teamId": 1
  }'
```

#### 4. Lister les infractions avec filtres combinables
```bash
# Toutes les infractions
curl -H "Authorization: Bearer <TOKEN>" "http://127.0.0.1:8000/api/infractions"

# Filtrer par écurie, pilote et/ou date
curl -H "Authorization: Bearer <TOKEN>" "http://127.0.0.1:8000/api/infractions?teamId=1&date=2026-09-06"
curl -H "Authorization: Bearer <TOKEN>" "http://127.0.0.1:8000/api/infractions?driverId=1"
```

---

## Architecture & choix techniques (repères rapides)

- **Entités (`src/Entity/`)** : `Engine`, `Team`, `Driver`, `Infraction`, `User` avec validation Symfony (`#[Assert\*]`) et contraintes SQL MySQL (`NOT NULL`, `UNIQUE`, `FOREIGN KEY`).
- **Services métier (`src/Service/`)** :
  - `InfractionService` : gère la création d'infraction, le plafond de 12 points maximum, la déduction de licence et le passage automatique au statut `suspendu` si `< 1` point.
  - `TeamDriverService` : impose la limite stricte de **3 pilotes max** et **2 titulaires max** par écurie sans jamais laisser de pilote sans écurie.
- **Sécurité & Logs** :
  - Double protection `ROLE_ADMIN` (`config/packages/security.yaml` + `#[IsGranted('ROLE_ADMIN')]`).
  - `ApiExceptionSubscriber` garantit que même les erreurs `401`, `403`, `404`, `405` et `500` renvoient du JSON sans jamais fuiter d'informations sensibles ; les erreurs techniques sont journalisées dans `var/log/` via `LoggerInterface` (Monolog).
