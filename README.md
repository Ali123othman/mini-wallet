Mini Wallet: a 3-tier microservices application

Users create an account, add money (simulated), send money to another user and see their history. The project is built as a cloud native application: containerized services, one database per service, configuration through environment variables, automated tests and image publishing with GitHub Actions, and deployment on AWS EC2.

Architecture
Browser
   |  http://localhost:8080   (on EC2: http://<public-ip>)
[Tier 1] frontend (nginx: web pages + API gateway)
   |-- /api/users/*    --> [Tier 2] users    --> [Tier 3] users-db
   |-- /api/wallet/*   --> [Tier 2] wallet   --> [Tier 3] wallet-db
   |-- /api/history    --> [Tier 2] history  --> [Tier 3] history-db

wallet --> users    (find the recipient)
wallet --> history  (report a deposit or transfer)

7 containers, 5 images: 4 built here (frontend, users, wallet, history) and the official mariadb:11.

Service	Responsibility	Data it owns
users	register, login, find a user	users
wallet	balance, deposit, transfer	wallets, outbox
history	list of operations	transactions

Technologies: HTML, CSS, JavaScript, PHP 8.2 on Apache, MariaDB 11, nginx, Docker, Docker Compose, GitHub Actions, AWS (VPC, EC2).

Design choices
Database per service. Each database is on its own private network, so only its service can reach it.
Stateless login. A signed token replaces PHP sessions; each service verifies it itself.
Private internal API. /internal/... is not forwarded by the gateway and needs a shared key.
Failure tolerance. If history is down, transfers still work. The wallet keeps the event in an outbox table and resends it on the next wallet request.
Money safety. Amounts are stored as cents; a transfer is one database transaction and cannot overdraw.
Secrets outside the code. Passwords and keys come from environment variables (.env), never from the images or the repository.
Data outside the containers. Each database keeps its files in a Docker volume.
Configuration

Copy .env.example to .env and set your own values (.env is never committed).

Variable	Purpose
DOCKERHUB_USER	Docker Hub username, used in the image names
TAG	Image tag to run (default latest; use a commit id to pin a version)
DB_PASSWORD	Password of the three databases
TOKEN_SECRET	Signs and verifies login tokens
INTERNAL_KEY	Protects service-to-service calls

Generate each secret with openssl rand -hex 16. The database password is fixed when a database is first created: if you change it later, reset with docker compose down -v.

Run locally

Requirement: Docker Desktop, running.

bash
docker compose up --build -d
docker compose ps          # wait until the services are "healthy"

Open http://localhost:8080 (change the left port in docker-compose.yml if it is already used). To test with two users, register two accounts, deposit on one and send to the other.

Automatic test (Git Bash, WSL, Linux or macOS): bash test.sh http://localhost:8080

bash
docker compose logs -f wallet    # logs of one service
docker compose stop              # stop, keep containers
docker compose down              # remove containers, keep data
docker compose down -v           # remove containers and delete data

The .sql files run only when a database is first created. After changing them, use down -v.

Look inside a database:

bash
docker compose exec users-db sh -c 'mariadb -u app -p"$MARIADB_PASSWORD" users_db -e "SHOW TABLES; SELECT id,name,email FROM users;"'
Demonstrate service independence
bash
docker compose stop history    # deposits still work; history shows "unavailable"
docker compose start history   # reload the page: the missed operation appears
CI/CD with GitHub Actions

The workflow .github/workflows/ci-cd.yml runs on every push and pull request.

test: builds the images, starts the whole stack with Docker Compose, waits until it is healthy and runs test.sh. If anything fails, the logs are printed and nothing is published.
publish (only on main, only if the tests passed): logs in to Docker Hub, builds the four images and pushes each one with two tags:
latest
the full commit id (an exact, traceable version, useful for rollbacks)

Repository secrets to create (Settings -> Secrets and variables -> Actions):

Secret	Value
DOCKERHUB_USERNAME	your Docker Hub username
DOCKERHUB_TOKEN	a Docker Hub access token with Read & Write permission

Networks, ports and volumes are not part of the images. They are created by docker-compose.yml when the containers run: in the test job, and on the server.

Publish the images manually
bash
docker login
docker compose build
docker compose push frontend users wallet history
Deploy on AWS EC2
1. Network (VPC)
Resource	Setting
VPC	10.0.0.0/16 (created with the "VPC and more" wizard)
Subnet	one public subnet
Internet gateway	attached to the VPC
Route table	0.0.0.0/0 -> internet gateway, associated with the subnet
Security group	SSH (22) from your own IP only; HTTP (80) from anywhere
2. Instance

Amazon Linux, t3.small, 20 GB disk (EBS), a key pair, public IP enabled, in the public subnet. Connect (login name is ec2-user on Amazon Linux):

bash
chmod 600 ~/.ssh/<key>.pem
ssh -i ~/.ssh/<key>.pem ec2-user@<public-ip>
3. Install Docker and Compose (once)
bash
sudo dnf install -y docker
sudo systemctl enable --now docker
sudo usermod -aG docker ec2-user

sudo mkdir -p /usr/local/lib/docker/cli-plugins
sudo curl -SL https://github.com/docker/compose/releases/latest/download/docker-compose-linux-x86_64 \
  -o /usr/local/lib/docker/cli-plugins/docker-compose
sudo chmod +x /usr/local/lib/docker/cli-plugins/docker-compose
exit        # log in again so the group change applies
4. Copy the deployment files

The server needs no source code, only a deploy folder:

deploy/
├── docker-compose.yml   (frontend port set to "80:80")
├── .env                 (your own secrets)
└── db/                  (the three .sql files)
bash
scp -i ~/.ssh/<key>.pem -r deploy ec2-user@<public-ip>:~/
5. Start
bash
cd ~/deploy
chmod 600 .env
docker compose config --images     # names must start with your Docker Hub username
docker compose pull
docker compose up -d --no-build
docker compose ps                  # wait until "healthy"

Open http://<public-ip>.

6. Update after a code change

Push to main; the pipeline publishes the new images. Then on the server:

bash
cd ~/deploy
docker compose pull
docker compose up -d --no-build

Containers are replaced, but the networks and volumes are reused, so no data is lost. To run a specific version, set TAG=<commit id> in .env before the commands above. Never run docker compose down -v on the server: it deletes the data.

7. Stop, restart, backups
Stopping the instance keeps the data (EBS disk); the public IP changes when it starts again. The containers restart on their own (restart: unless-stopped).
Terminating the instance deletes the disk and the data.
Backup example (copy the file to S3 if you want it off the server):
bash
docker compose exec -T users-db sh -c 'mariadb-dump -u app -p"$MARIADB_PASSWORD" users_db' > users-backup.sql
Security notes and limits
Passwords are hashed, SQL uses prepared statements, tokens are signed and expire after 1 hour.
Databases publish no ports and sit on private networks.
.env is kept out of the repository (.gitignore) and out of the images (specific COPY lines and .dockerignore).
This is a demo: there is no HTTPS, a stolen token works until it expires, and there is no rate limiting on login.
For production: HTTPS and a load balancer, private subnets for the services and databases, a managed database or regular backups, a secrets manager, shorter tokens with revocation, and an orchestrator (ECS or Kubernetes).
Folder layout
.github/workflows/   CI/CD pipeline (ci-cd.yml)
frontend/            web pages, nginx gateway config, Dockerfile, .dockerignore
services/            Dockerfile, common/lib.php, one folder per service, .dockerignore
db/                  one schema per database
docker-compose.yml
.env.example         template for the settings file
test.sh              end-to-end check