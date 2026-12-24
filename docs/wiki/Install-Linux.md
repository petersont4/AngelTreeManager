# 2. Install Linux

**This page:** putting Ubuntu Server on the computer, and connecting to it from your own computer.
**Skip it if:** your server already runs Ubuntu. If you haven't connected to it yet, go to [Connect from your own computer](#connect-from-your-own-computer).
**Finish first:** [Get a server](Get-a-Server.md)

Linux is an operating system, like Windows or macOS. This guide uses **Ubuntu Server 26.04 LTS**, which is free. "LTS" means that it gets security updates for years.

> **This erases everything on the server computer.** Copy off anything you want to keep first.

## Make a USB stick to install from

You need a USB stick of 8 GB or larger. It will be erased too.

1. On your own computer, go to [ubuntu.com/download/server](https://ubuntu.com/download/server) and download **Ubuntu 26.04 LTS** for Intel or AMD. A number after it, such as 26.04.1, is fine. The file ends in `.iso`.
2. Download and open [balenaEtcher](https://etcher.balena.io/), which works on Windows and Mac.
3. Choose the file you downloaded, choose the USB stick, and start. **Check that you picked the right drive.**
4. If Windows says that the drive has to be formatted when it is done, click Cancel.

## Start the server from the USB stick

1. Connect a screen, a keyboard and a network cable to the server computer, and plug in the USB stick.
2. Turn it on, and right away press the key for the boot menu a few times. It is often F12, F11, F10, F9 or Esc, and it may be shown on the screen for a moment.
3. Choose the USB stick.
4. Choose **Try or Install Ubuntu Server**.

## Answer the questions

There is no mouse here. Move with the arrow keys and Tab, tick a box with the space bar, and press Enter to choose. The wording can differ a little between versions. If a question isn't in this table, the answer already filled in is fine.

| Question | What to do |
| --- | --- |
| Language and keyboard | Choose yours |
| Type of installation | **Ubuntu Server**, not "minimized" |
| Network | Leave it. **Write down the address** it shows, such as `192.168.1.50`. Leave off the slash and what follows it. If there is none, check the network cable |
| Proxy | Leave it empty |
| Mirror | Leave it |
| Storage | **Use an entire disk**. Turn off "Set up this disk as an LVM group", so the whole disk gets used |
| Confirm | This is the moment the disk is erased |
| Profile | Your name, a name for the server such as `angeltree`, a username in lowercase, and a long password. **Write down the username and password** |
| Ubuntu Pro | Skip it for now |
| SSH | **Turn on "Install OpenSSH server"**. You need this to connect from your own computer |
| Featured software | Choose nothing, **not even Docker**. The next page installs it another way |

When it is done, choose **Reboot Now**, and take out the USB stick when it asks.

## Keep the same address

Your router gives the server its address, and can give it a different one later. Then nobody would find the site any more.

Log in to your router's settings, find the list of connected devices, and **reserve** the address for the server. Routers call this "address reservation", "DHCP reservation" or "static lease". If somebody else manages your network, ask them to do it.

A rented server already keeps its address.

## Connect from your own computer

From now on you can work from your own computer.

1. Open the program for typing commands:
   - **Windows:** open the Start menu, type `PowerShell` and open it.
   - **Mac:** press Command and the space bar, type `Terminal` and open it.
2. Type this, with your own username and the server's address, and press Enter:

   ```sh
   ssh maria@192.168.1.50
   ```

3. The first time, it asks if you are sure you want to connect. Type `yes` and press Enter.
4. Type your password and press Enter. **Nothing appears while you type a password.** That is normal.

### How to use this window

- Copy a command from this guide, paste it and press Enter. On a Mac, paste with Command+V. In PowerShell, use Ctrl+V or a right-click.
- Some steps have several lines in one box. Copy the whole box at once.
- The command is done when you see the line that ends in `$` or `#` again.
- Commands that start with `sudo` may ask for your password again.
- To leave, type `exit`. The server keeps running.

## Install the updates

```sh
sudo apt update && sudo apt upgrade -y
```

If it shows a purple or blue screen with a question, press Enter. Then restart the server:

```sh
sudo reboot
```

That disconnects you. Wait a minute and connect again with the same `ssh` command.

## Check that it worked

After connecting, this should show Ubuntu 26.04:

```sh
grep PRETTY_NAME /etc/os-release
```

---

**Next:** [Install Docker and git](Install-Docker-and-Git.md)
