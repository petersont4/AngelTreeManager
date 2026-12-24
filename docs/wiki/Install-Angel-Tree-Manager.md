# 4. Install Angel Tree Manager

**This page:** downloading the software, choosing its settings, starting it, and making your own account.
**Finish first:** [Install Docker and git](Install-Docker-and-Git.md), and connect to the server with `ssh`.

## Download it

```sh
cd ~
git clone https://github.com/petersont4/AngelTreeManager.git
cd AngelTreeManager
```

The last line goes into the folder with the software. **Do that every time you connect to the server**, because the commands in this guide only work there:

```sh
cd ~/AngelTreeManager
```

## Make the settings file

The settings are in a file called `.env`. These commands make it, and fill in two long random secrets:

```sh
cp docker/env.example .env
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
```

Run them only once. The database keeps the first password it got, so the site stops working if the password in this file changes later.

## Fill in the rest

Open the file:

```sh
nano .env
```

Nano is a simple text editor. Move with the arrow keys, because the mouse doesn't work here. Change these lines:

| Line | What to fill in |
| --- | --- |
| `APP_URL=` | `http://`, the server's address and `:8080`, such as `http://192.168.1.50:8080`. You change this on the next page |
| `APP_TIMEZONE=` | Your time zone from [this list](https://en.wikipedia.org/wiki/List_of_tz_database_time_zones), such as `America/New_York`, `America/Chicago`, `America/Denver` or `America/Los_Angeles` |
| `APP_NAME=` | The name at the top of the site. Keep the quotation marks around it |

Leave the other lines as they are. To save, press **Ctrl+O** and then **Enter**. To close, press **Ctrl+X**. Use Ctrl on a Mac too, not Command.

## Start it

```sh
docker compose up -d --build
```

The first time takes several minutes, and a lot of text goes by. From now on it starts by itself, also after the server restarts.

## Make your account

```sh
docker compose exec app php artisan app:create-administrator
```

It asks for your name, a username, an email address and a password. The email address can stay empty. This account can do everything, so choose a long password that you don't use anywhere else. You make the accounts for other people on the site itself, later.

## Check that it worked

On your own computer, open a web browser and go to the address you filled in at `APP_URL`, such as `http://192.168.1.50:8080`. You should see this page, and be able to log in:

![The page to sign in, asking for a username or email and a password](images/login.png)

If you don't, see [When something goes wrong](When-Something-Goes-Wrong.md).

> **Don't enter real information yet.** Until you finish the next page, passwords and names travel over the network without protection.

Want to look around first? [Try it with made-up data](Try-It-With-Made-Up-Data.md) now, while the site is still empty.

---

**Next:** [Web address and HTTPS](Web-Address-and-HTTPS.md)
