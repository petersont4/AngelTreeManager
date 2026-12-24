# 8. Set up the displays

**This page:** the screens for the warehouse and the waiting room on pickup day.
**Skip it if:** you won't use screens on pickup day.
**Finish first:** [Set up your first year](Set-Up-Your-First-Year.md)

- The **warehouse display** shows which bags to bring out, and who is checked in. It shows numbers only, no names.
- The **waiting room display** shows the names and numbers of the households that were called. It can play your videos next to them.

You need a TV or large screen for each, with a computer connected to it that has a web browser.

## Make an account for each screen

A screen gets its own account, which can't open anything else. That way, nobody can walk up to it and look at private information.

1. On your own computer, under **Site setup**, click **Users**, and then **New user**.
2. Name it after the screen, such as "Warehouse TV", with a username such as `warehouse`, and a password.
3. As the permission level, choose **Warehouse display** or **Waiting room display**.
4. Click **Create**.

## Start a screen

1. On the screen's computer, open the site's address in the browser.
2. If your site uses its own certificate, [trust it](Web-Address-and-HTTPS.md#trust-the-certificate-only-for-b) on this computer first.
3. Log in with the screen's account, and tick **Remember me**. The display opens by itself.
4. Click **Full screen**. In the waiting room, that also turns on the sound of the videos.

With HTTPS, the display asks the computer to keep the screen on. If it goes dark anyway, turn off sleep in that computer's settings.

To log a screen out, go to the site's address with `/dashboard` after it, such as `https://tree.example.org/dashboard`. The menu to log out is at the top right.

## Add videos for the waiting room

This is optional. Without videos, the called households fill the whole screen.

1. On your own computer, under **Site setup**, click **Waiting room videos**, and then **Upload a video**.
2. Choose an MP4 (H.264) or WebM file of up to 2 GB. Keep the window open until the upload is done.
3. Drag the videos into the order you want. They play one after another, over and over.

Good to know:

- The screen's computer downloads each video once and keeps it, so it needs enough free disk space. This needs HTTPS. Otherwise, the video comes from the server each time it plays.
- Don't upload anything private. Anyone who has the long, random address of a video can watch it without logging in.
- Keep your own copies of the videos, because the [backups](Updates-and-Backups.md) in this guide leave them out.
- If you use your own reverse proxy instead of the one in this guide, it may limit the size of uploads.

## Check that it worked

Each screen shows its own display after you log in, and it still does after you close the browser and open the site again. Try this before pickup day, with the same screens and computers.

---

**Next:** [Updates and backups](Updates-and-Backups.md)
