# Application Web HA — carrousel plein écran

Application PHP natif servie par deux serveurs Web (web1, web2) derrière un load balancer HAProxy, avec une base MySQL/MariaDB commune et des images partagées par NFS.

Elle affiche une image en plein écran avec son texte (stocké en base), l'heure en gras mise à jour chaque seconde, et un badge en bas de page indiquant **quel serveur Web a servi la page** : en rechargeant, on voit le load balancer alterner entre `web1` et `web2`. Chaque affichage est enregistré dans la table `logs`, ce qui prouve que les deux serveurs écrivent dans la même base.

## Architecture

```
                    ┌──────────────┐
   Navigateur ────► │   HAProxy    │  health-check : GET /health.php
                    └──────┬───────┘
                ┌──────────┴──────────┐
                ▼                     ▼
          ┌──────────┐          ┌──────────┐
          │   web1   │          │   web2   │   Apache + PHP 8.1+
          └────┬─────┘          └────┬─────┘
               │  MySQL (3306)       │
               ├──────────► BD ◄─────┤        MySQL 8 / MariaDB 10.6+
               │  NFS                │
               └──────────► Stockage ◄┘       /srv/images → /var/www/html/images
```

## Structure du projet

| Fichier | Rôle |
|---|---|
| `index.php` | Page principale : lit la table `images`, affiche le carrousel et le badge serveur (`gethostname()`). |
| `config.php` | Paramètres MySQL et `$IMAGES_DIR` (variables d'environnement > `config.local.php` > valeurs par défaut). |
| `config.local.php.example` | Modèle de surcharge locale, à copier en `config.local.php` (ignoré par Git). |
| `health.php` | Health-check HAProxy : répond `200 OK` sans toucher à la base. |
| `log_view.php` | `POST image_id=…` : insère une ligne dans `logs` avec le nom du serveur. |
| `schema.sql` | Création de la base, des tables `images` et `logs`, et des 5 images d'exemple. |
| `style.css` | Mise en page plein écran, texte, heure, boutons, badge. |
| `script.js` | Horloge, auto-rotation (5 s), boutons et flèches clavier, appel à `log_view.php`. |
| `haproxy/haproxy.cfg` | Configuration complète du load balancer HAProxy. |
| `images/` | Images de développement (`img1.jpg` à `img5.jpg`). En production, ce dossier est le point de montage NFS. |

Comportements utiles :

- Seules les images présentes dans `$IMAGES_DIR` sont affichées : si le NFS n'est pas monté, la page reste propre au lieu d'afficher des images cassées.
- Si MySQL est injoignable, la page répond `503` avec un message neutre ; le détail est écrit dans le journal d'erreurs Apache.
- `health.php` ne dépend ni de MySQL ni du NFS : HAProxy retire un serveur Web seulement si Apache/PHP ne répond plus.

## Déploiement

Commandes données pour Debian/Ubuntu. Adresses d'exemple à adapter : BD `192.168.56.30`, stockage `192.168.56.40`, réseau `192.168.56.0/24`.

### 1. VM Base de données

```bash
sudo apt install -y mariadb-server        # ou mysql-server
sudo mysql < schema.sql

sudo mysql -e "
  CREATE USER 'webapp'@'192.168.56.%' IDENTIFIED BY 'mot_de_passe_reel';
  GRANT SELECT ON webapp_ha.images TO 'webapp'@'192.168.56.%';
  GRANT SELECT, INSERT ON webapp_ha.logs TO 'webapp'@'192.168.56.%';
"
```

Autoriser les connexions réseau : dans `/etc/mysql/mariadb.conf.d/50-server.cnf` (ou `/etc/mysql/mysql.conf.d/mysqld.cnf`), remplacer `bind-address = 127.0.0.1` par l'IP de la VM, puis `sudo systemctl restart mariadb`.

### 2. VM Stockage (NFS)

```bash
sudo apt install -y nfs-kernel-server
sudo mkdir -p /srv/images
sudo cp images/*.jpg /srv/images/
echo '/srv/images 192.168.56.0/24(ro,sync,no_subtree_check)' | sudo tee -a /etc/exports
sudo exportfs -ra
```

Le partage est en lecture seule (`ro`) : les serveurs Web ne font que lire les images.

### 3. VM Web (à faire sur web1 puis web2)

```bash
sudo hostnamectl set-hostname web1        # web2 sur la seconde VM : c'est ce nom qu'affiche le badge
sudo apt install -y apache2 php libapache2-mod-php php-mysql nfs-common

# Copier l'application
sudo rm -f /var/www/html/index.html       # sinon Apache sert la page par défaut au lieu d'index.php
sudo cp index.php config.php health.php log_view.php style.css script.js /var/www/html/
sudo mkdir -p /var/www/html/images

# Monter le NFS de façon persistante
echo '192.168.56.40:/srv/images /var/www/html/images nfs ro,_netdev 0 0' | sudo tee -a /etc/fstab
sudo mount -a
ls /var/www/html/images                   # doit lister img1.jpg … img5.jpg
```

Configurer l'accès à la base, au choix :

- **Variables Apache** (recommandé) : ajouter dans `/etc/apache2/sites-available/000-default.conf`, à l'intérieur du `<VirtualHost>` :
  ```apache
  SetEnv DB_HOST 192.168.56.30
  SetEnv DB_PASS mot_de_passe_reel
  ```
  puis `sudo systemctl reload apache2`.
- **Fichier local** : `sudo cp config.local.php.example /var/www/html/config.local.php` puis l'éditer.

Sur Rocky/AlmaLinux (SELinux actif), autoriser Apache à utiliser le NFS et MySQL :

```bash
sudo setsebool -P httpd_use_nfs on httpd_can_network_connect_db on
```

### 4. VM Load balancer (HAProxy)

La configuration complète est dans [`haproxy/haproxy.cfg`](haproxy/haproxy.cfg) : frontend sur le port 80, répartition `roundrobin` entre web1 et web2, health-check sur `/health.php` toutes les 2 s, en-tête `X-Served-By` et page de statistiques sur le port 8404.

```bash
sudo apt install -y haproxy
sudo cp haproxy/haproxy.cfg /etc/haproxy/haproxy.cfg   # adapter les IP des serveurs et du réseau

# Mot de passe de la page de stats, hors du dépôt Git (fichier lisible par root seulement)
echo "HAPROXY_STATS_PASSWORD=$(openssl rand -base64 18)" | sudo tee -a /etc/default/haproxy > /dev/null
sudo chmod 600 /etc/default/haproxy
sudo sh -c 'set -a; . /etc/default/haproxy; haproxy -c -f /etc/haproxy/haproxy.cfg'   # doit afficher "Configuration file is valid"
sudo systemctl enable haproxy
sudo systemctl restart haproxy   # restart (pas reload) pour relire /etc/default/haproxy
```

Page de statistiques : `http://<IP_HAPROXY>:8404/stats`, utilisateur `admin`, mot de passe généré ci-dessus. Elle est en lecture seule et accessible uniquement depuis le réseau `192.168.56.0/24`. Si `HAPROXY_STATS_PASSWORD` est absent, HAProxy refuse de démarrer (HAProxy 2.4 minimum : Debian 12, Ubuntu 22.04). Après un changement de mot de passe : `sudo systemctl restart haproxy`.

## Vérification

```bash
# Health-check direct sur chaque serveur Web (doit afficher OK)
curl -s http://192.168.56.11/health.php

# Répartition de charge : le nom du serveur doit alterner
for i in $(seq 1 6); do curl -sI http://<IP_HAPROXY>/ | grep -i x-served-by; done

# Test de bascule : arrêter Apache sur web1, le site doit rester servi par web2
sudo systemctl stop apache2               # sur web1
```

Sur la VM BD, voir quel serveur a enregistré les affichages :

```sql
SELECT serveur_web, COUNT(*) AS affichages, MAX(`timestamp`) AS dernier
FROM webapp_ha.logs
GROUP BY serveur_web;
```

## Tester en local

Prérequis : PHP 8.1+ avec l'extension `pdo_mysql`, et un MySQL/MariaDB local (sur macOS : `brew install php mariadb && brew services start mariadb`).

```bash
mysql -u root < schema.sql
mysql -u root -e "CREATE USER IF NOT EXISTS 'webapp'@'localhost' IDENTIFIED BY 'webapp_password';
                  GRANT SELECT ON webapp_ha.images TO 'webapp'@'localhost';
                  GRANT SELECT, INSERT ON webapp_ha.logs TO 'webapp'@'localhost';"

php -S localhost:8080
```

Ouvrir http://localhost:8080. Le badge affiche le nom de votre machine. Health-check : `curl -i http://localhost:8080/health.php`.

Les valeurs par défaut de `config.php` (`localhost` via le socket Unix, `webapp` / `webapp_password`) fonctionnent sans autre réglage.

## Git / GitHub

Le dépôt local est initialisé sur la branche `main`. Après avoir créé un dépôt vide sur GitHub :

```bash
git remote add origin https://github.com/<utilisateur>/<depot>.git
git push -u origin main
```

## Limites connues

- Aucune interface d'administration : les images s'ajoutent en copiant le fichier dans `/srv/images` puis en insérant une ligne dans la table `images`.
- La base MySQL et le serveur NFS restent des points uniques de défaillance ; seule la couche Web est redondée.
- `log_view.php` n'a pas de limitation de débit : acceptable pour une démo, à protéger avant une exposition publique.
