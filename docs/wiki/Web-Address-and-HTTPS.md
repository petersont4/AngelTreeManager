# 5. Web address and HTTPS

**This page:** protecting the connection to the site.
**Skip it if:** you already have a reverse proxy that handles HTTPS. Then set `APP_URL` and `TRUSTED_PROXIES` in `.env`, and run `docker compose up -d`.
**Finish first:** [Install Angel Tree Manager](Install-Angel-Tree-Manager.md)

HTTPS is what makes the address of a website start with `https://`. You need it for two reasons:

- Without it, others on the network could read names, addresses and passwords.
- Phones only let a website use the camera with HTTPS, and scanning tags needs the camera.

A small extra program called Caddy takes care of it.

## Choose A or B

| | A. With your own web address | B. Without one |
| --- | --- | --- |
| People go to | `https://tree.example.org` | `https://192.168.1.50` |
| Works from | Anywhere | Only your own network |
| On each device | Nothing to do | Install a certificate once |
| Costs | A domain name, paid each year | Nothing |
| Choose it if | You rent a server, or have a domain name | The server is at your office, and only people there use the site |

A is easier for the people who use the site, but anyone on the internet can then open the login page. Give everyone a strong password.

## A. With your own web address

### Point the address at your server

1. If your organization has a website, you already have a domain name, and can add a name in front of it, such as `tree.example.org`. Otherwise, buy one from a domain name company.
2. In the settings where the domain name is managed, look for "DNS". Add a record of type **A**, with the name `tree` and the server's public IP address as its value. Whoever manages your website can do this for you.
3. Make sure the server can be reached from the internet on ports **80** and **443**:
   - **Rented server:** if the company has a firewall in its control panel, allow both ports there.
   - **At your office:** in your router's settings, forward both ports to the server. The public address for step 2 is the one your internet company gives you, not the one that starts with 192.168 or 10. If that address changes from time to time, ask them for a fixed one.
4. Wait until the new address works. It can take from a few minutes to a few hours. On the server, this command shows your public address once it does:

   ```sh
   getent ahostsv4 tree.example.org
   ```

### Make the settings for Caddy

Replace the example with your own address, without `https://`, and run it:

```sh
ADDRESS=tree.example.org
```

Then copy this whole box as it is:

```sh
cd ~/AngelTreeManager
cat > Caddyfile <<EOF
$ADDRESS {
    reverse_proxy app:80
}
EOF
```

Now go to [Start Caddy](#start-caddy).

## B. Without a web address

The site makes its own certificate, and each device has to be told once to trust it. First make sure that the server [keeps the same address](Install-Linux.md#keep-the-same-address).

Replace the example with your server's address, and run it:

```sh
ADDRESS=192.168.1.50
```

Then copy this whole box as it is:

```sh
cd ~/AngelTreeManager
cat > Caddyfile <<EOF
{
    default_sni $ADDRESS
}

http://$ADDRESS {
    handle /root.crt {
        root * /data/caddy/pki/authorities/local
        header Content-Type application/x-x509-ca-cert
        file_server
    }
    handle {
        redir https://$ADDRESS{uri}
    }
}

https://$ADDRESS {
    tls internal
    reverse_proxy app:80
}
EOF
```

Continue with [Start Caddy](#start-caddy), and then [trust the certificate](#trust-the-certificate-only-for-b) on each device.

## Start Caddy

This is the same for A and B. Stay in the same window, because it still remembers the address you filled in. Copy the whole box as it is:

```sh
cat > compose.override.yaml <<'EOF'
services:
  app:
    ports: !reset []
  caddy:
    image: caddy:2
    restart: unless-stopped
    depends_on:
      - app
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy-data:/data

volumes:
  caddy-data:
EOF
sed -i "s|^APP_URL=.*|APP_URL=https://$ADDRESS|; s|^TRUSTED_PROXIES=.*|TRUSTED_PROXIES=*|" .env
docker compose up -d
```

This also closes the old address that ended in `:8080`, so nobody can use the site without HTTPS by accident.

Did you make a mistake in the address? Start again from the `ADDRESS=` line, run all the boxes again, and then run `docker compose restart caddy`.

## Trust the certificate (only for B)

Do this once on every computer, phone and tablet that will use the site. Until then, the browser warns that the connection is not private.

The certificate is at `http://`, your server's address and `/root.crt`, such as `http://192.168.1.50/root.crt`. Type the `http://` too. The menus below can differ a little between versions.

A device that trusts this certificate trusts every certificate your server makes, so keep the server itself well protected.

**iPhone and iPad**

1. Open the certificate's address in **Safari**, and allow the download.
2. Open **Settings**, tap **Profile Downloaded** near the top, and install it.
3. Go to **Settings > General > About > Certificate Trust Settings**, and turn on the switch for "Caddy Local Authority". It doesn't work without this step.

**Android**

1. Open the certificate's address in Chrome, and download the file.
2. Open **Settings** and search for "CA certificate". It is usually under Security, in "Encryption & credentials" and "Install a certificate".
3. Choose **CA certificate**, accept the warning, and pick the file.

**Windows**

1. Open the certificate's address in your browser, and open the downloaded file.
2. Click **Install Certificate**, and choose **Local Machine**.
3. Choose **Place all certificates in the following store**, click **Browse**, pick **Trusted Root Certification Authorities**, and finish.
4. Close the browser completely and open it again.

**Mac**

1. Open the certificate's address in your browser, and open the downloaded file. Keychain Access opens. If it asks where to put it, choose **System**.
2. Find "Caddy Local Authority" in the list and double-click it.
3. Open **Trust**, set "When using this certificate" to **Always Trust**, and close the window.

## Check that it worked

1. Open your new address, starting with `https://`. There should be no warning, and you should be able to log in.
2. Do the same on a phone, and tap the scan button next to the search bar. The phone should ask to use the camera.

If not, see [When something goes wrong](When-Something-Goes-Wrong.md).

---

**Next:** [Set up your first year](Set-Up-Your-First-Year.md)
