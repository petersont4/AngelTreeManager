# 7. Address suggestions

**This page:** letting the site suggest addresses while somebody types.
**Skip it if:** you don't mind typing whole addresses. You can always do this later.
**Finish first:** [Install Angel Tree Manager](Install-Angel-Tree-Manager.md)

The site keeps its own copy of the addresses in your area. That means nothing you type is sent to another company. It only has addresses in the United States.

## Choose your zip codes

1. Write down the zip codes your households live in.
2. Shorten them to the digits they have in common, at least two. For example, `410` covers every zip code from 41000 to 41099. A larger area takes longer to load and uses more space.
3. If they don't all start the same, list more than one with commas between them, such as `410,45202`.

## Load the addresses

Connect to the server with `ssh`, and open the settings:

```sh
cd ~/AngelTreeManager
nano .env
```

Find the line `ADDRESS_ZIP_CODES=` and put your digits after it, such as `ADDRESS_ZIP_CODES=410`. Save with **Ctrl+O** and **Enter**, and close with **Ctrl+X**. Then run:

```sh
docker compose up -d
docker compose exec app php artisan app:load-addresses
```

The second command downloads the addresses, which can take a few minutes. It ends with the number of addresses that are ready.

## Check that it worked

On the site, open **Locations** under **Site setup**, click **New location**, and start typing an address in your area in the **Address** box. Suggestions should appear below it. Choosing one fills in the city, state and zip code too.

If an address isn't suggested, type it by hand. Some parts of the country are more complete than others.

## Once a year

Run the last command again before registration opens, to pick up new homes. It replaces the old list, and keeps the old one if anything goes wrong.

The addresses are a free download from [Overture Maps](https://docs.overturemaps.org/attribution/#addresses).

---

**Next:** [Set up the displays](Set-Up-the-Displays.md)
