# 1. Get a server

**This page:** choosing the computer that will run Angel Tree Manager.
**Skip it if:** you already have a server.

A server is a computer that stays on, so everyone else can reach the site at any time. It doesn't need a screen or keyboard after it is set up.

## How large it should be

| | Suggested |
| --- | --- |
| Processor | 2 cores, Intel or AMD, 64-bit |
| Memory | 4 GB |
| Disk | 40 GB, or more if you will show long videos in the waiting room |

Most office computers from the last ten years have more than this.

## Choose one of these

### A computer at your office

An older desktop or a small mini PC works well.

- **Good:** nothing to pay each month, and the information stays in your building.
- **Less good:** using the site from somewhere else takes extra work, and somebody has to look after the computer.
- Installing Linux **erases everything on it**, so copy off anything you want to keep.
- Connect it to your network with a cable, and put it somewhere it won't be unplugged.

### A rented server

Many companies rent out small servers by the month, often called a "VPS" or "cloud server".

- **Good:** it works from anywhere, no hardware to look after, and HTTPS is easier to set up later.
- **Less good:** there is a monthly bill, and the login page can be reached by anyone on the internet, so strong passwords matter more.
- When you order it, choose **Ubuntu 26.04 LTS** as the operating system and the size from the table above. You can then skip the Install Linux page.
- If the company offers backups of the whole server, turn them on.
- After ordering, you get the server's **IP address** (four numbers with dots, such as 203.0.113.20), a username and a way to log in. Keep those.

### A virtual machine

If your organization already has a server that runs virtual machines, ask whoever manages it for one with the size from the table and Ubuntu Server 26.04 LTS.

## Which one?

If everyone who uses the site will be in one building, use a computer at your office. If people will use it from several places, rent a server.

## Check that it worked

You have a computer that may be erased, or the IP address and login of a rented server or virtual machine.

---

**Next:** [Install Linux](Install-Linux.md), or [Install Docker and git](Install-Docker-and-Git.md) if your server already has Ubuntu
