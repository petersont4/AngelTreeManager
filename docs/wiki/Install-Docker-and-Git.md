# 3. Install Docker and git

**This page:** installing the two programs that Angel Tree Manager needs.
**Skip it if:** `docker compose version` and `git --version` both show a version, and Compose is 2.24.4 or newer.
**Finish first:** [Install Linux](Install-Linux.md), and connect to the server with `ssh`.

- **Docker** runs the site and its database, each with everything it needs already inside.
- **Git** downloads Angel Tree Manager, and its updates later.

The command below also adds three small tools that most servers already have: a text editor, one that makes passwords, and one that runs something every night.

## Install them

```sh
sudo apt update
sudo apt install -y docker.io docker-compose-v2 docker-buildx git nano openssl cron
```

These come from Ubuntu, so they get updates along with the rest of the server. Docker's own [instructions](https://docs.docker.com/engine/install/ubuntu/) install a newer version in more steps. Either works, but don't do both.

## Allow yourself to use Docker

```sh
sudo usermod -aG docker $USER
```

This only takes effect when you log in again. Type `exit`, then connect again with the `ssh` command.

Anyone who can use Docker has full control over the server, so only do this for people you trust with that.

## Check that it worked

```sh
docker run --rm hello-world
docker compose version
git --version
```

The first one should say "Hello from Docker!", and the other two show a version. If it says "permission denied", you haven't logged out and in again yet.

---

**Next:** [Install Angel Tree Manager](Install-Angel-Tree-Manager.md)
