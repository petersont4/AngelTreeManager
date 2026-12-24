# When something goes wrong

Find what you see in the list below. For most of these you connect to the server with `ssh` first, and go to the right folder:

```sh
cd ~/AngelTreeManager
```

## First, see what is running

```sh
docker compose ps
```

You should see `app` and `db`, and also `caddy` once you have HTTPS. Each should say "Up". If one is missing or says "Restarting", this shows its last messages:

```sh
docker compose logs --tail 50
```

Starting everything again is safe, and often helps:

```sh
docker compose up -d
```

## Connecting to the server

**`ssh` says "Connection timed out" or "No route to host".**
Check that the server is on and its network cable is plugged in. Its address may have changed. Look it up in your router, and [reserve it](Install-Linux.md#keep-the-same-address).

**`ssh` says "Connection refused".**
The server is on, but doesn't accept connections. Connect a screen and keyboard to it, log in, and run `sudo apt install -y openssh-server`.

**`ssh` says "Permission denied".**
The username or password is wrong. Both have to be exactly what you chose while installing Linux, including capitals.

**`ssh` warns that the "remote host identification has changed".**
This is normal if you just reinstalled the server. Run `ssh-keygen -R` with the server's address after it, on your own computer, and try again. If you didn't change anything, find out why before you connect.

## Commands

**"no configuration file provided: not found".**
You are in the wrong folder. Run `cd ~/AngelTreeManager` first.

**"permission denied" about Docker.**
Type `exit` and connect again. If that doesn't help, do [this step](Install-Docker-and-Git.md#allow-yourself-to-use-docker) again.

**"Set APP_KEY in .env", or the same about another setting.**
That line in the settings file is empty. See [Make the settings file](Install-Angel-Tree-Manager.md#make-the-settings-file).

**"port is already allocated" or "address already in use".**
Another program on the server uses the same port. If it is about 8080, change `APP_PORT` in `.env` to another number, such as 8090, use that number in `APP_URL` too, and run `docker compose up -d`. If it is about 80 or 443, there is another website on this server, and you need someone who knows how it was set up.

**"no space left on device".**
The disk is full. Clear out what Docker doesn't use any more. This doesn't touch your information:

```sh
docker image prune -f
docker builder prune -f
df -h /
```

The last command shows how much space is left.

## The site

**The browser can't find or reach the site.**
See if everything is running, as described at the top. Check that you typed the address exactly, with `http://` or `https://` in front. Without your own web address, the device has to be on the same network as the server, so turn off mobile data and VPNs on a phone.

**The page looks broken: no colors, and everything is in one long list.**
`APP_URL` in `.env` isn't the same as the address you use. Fix it, and run `docker compose up -d`.

**The browser says "not private" or "not secure".**
- *With your own web address:* Caddy couldn't get a certificate. Run `docker compose logs --tail 50 caddy` to see why. Usually the address doesn't point to the server yet, or ports 80 and 443 can't be reached from the internet.
- *Without one:* this device doesn't [trust the certificate](Web-Address-and-HTTPS.md#trust-the-certificate-only-for-b) yet. On an iPhone, the switch in step 3 is easily missed.

**It says "Server error" or shows the number 500.**
Run `docker compose logs --tail 50 app` and look at the last messages. If this started when `DB_PASSWORD` in `.env` was changed, put the old password back. The one from your last backup is in its `settings.env` file.

**The number 502 or an empty page.**
The site is probably still starting. Wait a minute and try again.

**The camera doesn't open for scanning.**
The address has to start with `https://`. If it does, the browser was probably told not to allow the camera. Look for the camera in the site's settings in the browser, and allow it.

**The site doesn't work from inside your office, but it does from elsewhere.**
Some routers can't send you to your own public address. Ask whoever manages your network to make the web address point to the server's own address inside the office.

## Accounts

**Somebody forgot their password.**
An administrator can choose a new one: open **Users** under **Site setup**, open their account, and fill in a new password.

**The only administrator forgot their password.**
Make another administrator on the server, log in with it, and give the first one a new password:

```sh
docker compose exec app php artisan app:create-administrator
```

**Someone doesn't see a page or a button.**
Their permission level doesn't include it. Change their level under **Users**, or what the level may do under **Permission levels**.

## Still stuck?

[Open an issue](https://github.com/petersont4/AngelTreeManager/issues) with what you did, what you expected, what happened instead, and the version at the bottom of the page. **Everyone can read issues**, so leave out names, addresses and passwords, also in screenshots and messages you copy.
