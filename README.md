# Mini Wallet: a 3-tier microservices application

Users create an account, add money (simulated), send money to another user and see their history.

## Architecture

```
Browser
   |  http://localhost:8080
[Tier 1] frontend (nginx: web pages + API gateway)
   |-- /api/users/*    --> [Tier 2] users    --> [Tier 3] users-db
   |-- /api/wallet/*   --> [Tier 2] wallet   --> [Tier 3] wallet-db
   |-- /api/history    --> [Tier 2] history  --> [Tier 3] history-db

wallet --> users    (find the recipient)
wallet --> history  (report a deposit or transfer)
```

7 containers, 5 images: 4 built here (frontend, users, wallet, history) and `mariadb:11`.

| Service | Responsibility | Data it owns |
|---|---|---|
| users | register, login, find a user | users |
| wallet | balance, deposit, transfer | wallets, outbox |
| history | list of operations | transactions |

Technologies: HTML, CSS, JavaScript, PHP 8.2 on Apache, MariaDB 11, nginx, Docker Compose.

## Design choices

- **Database per service.** Each database is on its own private network, so only its service can reach it.
- **Stateless login.** A signed token replaces PHP sessions; each service verifies it itself.
- **Private internal API.** `/internal/...` is not forwarded by the gateway and needs a shared key.
- **Failure tolerance.** If `history` is down, transfers still work. The wallet keeps the event in an
  `outbox` table and resends it on the next wallet request.
- **Money safety.** Amounts are stored as cents; a transfer is one database transaction and cannot overdraw.

## Run

Requirement: Docker Desktop, running.

```bash
docker compose up --build -d
docker compose ps          # wait until the services are "healthy"
```

Open http://localhost:8080. To test with two users, register two accounts, deposit on one and send to the other.

Automatic test (Git Bash, Linux or macOS): `bash test.sh`

```bash
docker compose logs -f wallet    # logs of one service
docker compose down              # stop, keep data
docker compose down -v           # stop and delete data
```

The `.sql` files run only when a database is first created. After changing them, use `down -v`.

## Demonstrate service independence

```bash
docker compose stop history    # deposits still work; history shows "unavailable"
docker compose start history   # reload the page: the missed operation appears
```

## Publish to Docker Hub

1. Copy `.env.example` to `.env`, set `DOCKERHUB_USER` and change the passwords and keys.
2. Then:

```bash
docker compose down -v           # needed if you already ran with the default password
docker compose build
docker login
docker compose push frontend users wallet history
```

## Deploy on another machine

Copy `docker-compose.yml`, the `db` folder and your `.env`, then:

```bash
docker compose pull
docker compose up -d --no-build
```

The site listens on `127.0.0.1` only. A public deployment would also need HTTPS, strong secrets,
login rate limiting, and protection against duplicate form submissions.

## Folder layout

```
frontend/         web pages, nginx gateway config, Dockerfile
services/         Dockerfile, common/lib.php, and one folder per service
db/               one schema per database
docker-compose.yml
test.sh           end-to-end check
```
