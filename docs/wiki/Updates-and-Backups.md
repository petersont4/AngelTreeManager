# 9. Updates and backups

**This page:** making a copy of your information every night, putting it back, and installing new versions.
**Finish first:** [Install Angel Tree Manager](Install-Angel-Tree-Manager.md)

Connect to the server with `ssh` for everything on this page.

## Make the backup command

Copy this whole box once. It makes a small program that saves a backup:

```sh
cat > ~/backup.sh <<'EOF'
#!/bin/bash
# Saves the database and the settings in ~/backups, and deletes backups older than 30 days.
set -euo pipefail
umask 077
cd ~/AngelTreeManager
folder=~/backups/$(date +%Y-%m-%d-%H%M)
mkdir -p "$folder"
docker compose exec -T db pg_dump -U angeltree angeltree > "$folder/database.sql"
cp .env "$folder/settings.env"
for file in Caddyfile compose.override.yaml; do
    if [ -f "$file" ]; then cp "$file" "$folder/"; fi
done
find ~/backups -mindepth 1 -maxdepth 1 -type d -mtime +30 -exec rm -r {} +
echo "Saved in $folder"
EOF
chmod +x ~/backup.sh
```

Now you can make a backup at any time. Try it:

```sh
~/backup.sh
```

It should answer "Saved in" and the name of a folder.

The backup has all households, tags, accounts and settings. It doesn't have the waiting room videos, because those are large. Keep your own copies of them.

## Make one every night

Copy this whole box once:

```sh
(crontab -l 2>/dev/null | grep -v backup.sh; echo '0 2 * * * $HOME/backup.sh > $HOME/backup.log 2>&1') | crontab -
```

This makes a backup at 2:00 every night, by the server's clock. The next day, check that there is a new one:

```sh
ls ~/backups
cat ~/backup.log
```

## Keep a copy somewhere else

A backup that is only on the server is lost if the server breaks or is stolen. Copy the backups to another computer once a week, and every day around pickup.

Do this on **your own computer**, in a new PowerShell or Terminal window that isn't connected to the server. Use your own username and address:

```sh
scp -r maria@192.168.1.50:backups angel-tree-backups
```

This puts them in a folder called `angel-tree-backups` in your home folder.

**The backups have names, addresses and passwords in them.** Keep them on a computer that is locked with a password, and don't email them.

## Put a backup back

> This replaces everything that is on the site now with what was in the backup.

### On the same server

See which backups there are:

```sh
ls ~/backups
```

Fill in the one you want in the first line:

```sh
BACKUP=2027-12-01-0200
```

Then copy this whole box:

```sh
cd ~/AngelTreeManager
if [ -s ~/backups/$BACKUP/database.sql ]; then
    docker compose stop app
    docker compose exec -T db dropdb -U angeltree angeltree
    docker compose exec -T db createdb -U angeltree angeltree
    docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U angeltree angeltree < ~/backups/$BACKUP/database.sql > /dev/null
    docker compose start app
else
    echo "There is no backup called $BACKUP. Nothing was changed."
fi
```

### On a new server

1. Follow [Install Linux](Install-Linux.md) and [Install Docker and git](Install-Docker-and-Git.md) on the new server.
2. On your own computer, copy the backups to it:

   ```sh
   scp -r angel-tree-backups maria@192.168.1.50:backups
   ```

3. On the new server, fill in the backup you want:

   ```sh
   BACKUP=2027-12-01-0200
   ```

4. Download the software, and use the settings from the backup instead of making new ones:

   ```sh
   cd ~
   git clone https://github.com/petersont4/AngelTreeManager.git
   cd AngelTreeManager
   cp ~/backups/$BACKUP/settings.env .env
   docker compose up -d --build
   ```

5. Put the information back with the last box under [On the same server](#on-the-same-server).
6. Do the steps in [Web address and HTTPS](Web-Address-and-HTTPS.md) again, because the new server may have another address. If you chose B there, every device has to trust the new certificate.
7. Make the backup command again, and the nightly backup.

## Install a new version

The version you have is at the bottom of every page. New ones, and what changed in them, are on the [releases page](https://github.com/petersont4/AngelTreeManager/releases).

Don't update during pickup day, or right before it. Make a backup first, and only continue if it says "Saved in":

```sh
~/backup.sh
```

Then:

```sh
cd ~/AngelTreeManager
git pull
docker compose up -d --build
```

The site is away for a moment while it starts again. Afterwards, look at the version at the bottom of the page.

If the first number of the version went up, such as from 1.4.0 to 2.0.0, read the release's page first. That version needs more from you than these steps.

## Update the rest of the server

Once a month, update Ubuntu, the database and the other parts the site is built on:

```sh
sudo apt update && sudo apt upgrade -y
cd ~/AngelTreeManager
docker compose build --pull
docker compose pull --ignore-buildable
docker compose up -d
docker image prune -f
```

The last command clears out old parts that aren't used any more. If Ubuntu says that a restart is needed, run `sudo reboot` when nobody is using the site.

## Check that it worked

- `ls ~/backups` shows a backup from last night.
- There is a copy on another computer.
- You have tried once to put a backup back, before the season starts.

---

**That's the whole setup.** Keep [When something goes wrong](When-Something-Goes-Wrong.md) at hand, or go back to the [list of pages](Home.md).
