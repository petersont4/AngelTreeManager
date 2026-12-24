# Try it with made-up data

**This page:** filling the site with an invented program, so you can look around and practice.
**Skip it if:** you want to start with your own program right away.
**Finish first:** [Install Angel Tree Manager](Install-Angel-Tree-Manager.md)

> **This deletes everything on the site first:** all households, accounts, settings, and the list of waiting room videos. Never do it after you have entered real information.
>
> **Don't do it on a server that people can reach from the internet**, such as a rented one. The passwords below are easy to guess, and one of the accounts can do everything.

You get 500 households with 2,000 children, 10 locations, printed and returned tags, and households that are waiting, called up and picked up.

## Load it

```sh
cd ~/AngelTreeManager
docker compose exec app php artisan migrate:fresh --seeder=DemoSeeder
```

It asks if you are sure. Choose **Yes** with the arrow keys and press Enter. It takes a minute or so.

## Log in

The password is the same as the username.

| Username | Shows you |
| --- | --- |
| `admin` | Everything |
| `staff` | What your staff will see |
| `volunteer` | What volunteers will see |
| `warehouse` | The warehouse display |
| `waitingroom` | The waiting room display |

Pickup is on the day you load the data, around that time. To practice pickup on another day, load it again.

## Go back to an empty site

**Do this before you enter anything real.** It deletes the made-up data, and you make your own account again:

```sh
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan app:create-administrator
```

If you had [address suggestions](Address-Suggestions.md), load those again too. If you had waiting room videos, upload them again.

## Check that it worked

After going back to an empty site, `admin` with the password `admin` should no longer work, and the homepage says "No program year is set up yet".

---

**Next:** [Web address and HTTPS](Web-Address-and-HTTPS.md), or back to the [list of pages](Home.md)
