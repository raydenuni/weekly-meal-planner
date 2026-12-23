# Putting the app on DreamHost

You do steps 1 to 9 once. After that, publishing an update is [one command](#publishing-an-update).

DreamHost changes its panel from time to time, so a button may have a slightly different name from the one here. Each step links to DreamHost's own instructions.

**Keep passwords private.** Type them only into DreamHost or the server, never into a chat, an email or a file in this project.

## 1. Create the website

1. In the [DreamHost panel](https://panel.dreamhost.com), open **Manage Websites** and [add a website](https://help.dreamhost.com/hc/en-us/articles/360049378932-Adding-a-website-and-hosting). Use a new subdomain, such as `meals.example.com`, so nothing you already have is affected.
2. Note the **username** the website runs under.
3. In the website's settings, choose **PHP 8.3**.
4. [Add the free Let's Encrypt certificate](https://help.dreamhost.com/hc/en-us/articles/216539548-Adding-a-free-Let-s-Encrypt-certificate). Leave the automatic HTTPS setting on.

## 2. Create the database

Follow [Creating a MySQL database](https://help.dreamhost.com/hc/en-us/articles/221691727-Creating-a-MySQL-database). Make a new database with its own new user, and keep these four things in your password manager:

- hostname, such as `mysql.example.com`
- database name
- username
- password

A new hostname can take up to 4 hours to start working.

## 3. Allow yourself to log in to the server

On the **SFTP Users & Files** page, find the username from step 1 and [turn on Secure Shell Access (SSH)](https://help.dreamhost.com/hc/en-us/articles/216385837-Creating-a-user-with-Shell-SSH-access). The same page shows the server's name and lets you set the user's password. Wait a few minutes.

## 4. Log in

Open **Terminal** on a Mac, or **PowerShell** on Windows. Type this with your own username and server name, then press Enter:

```
ssh username@server-name.dreamhost.com
```

If it asks whether to continue connecting, type `yes`. Then enter the user's password. Nothing appears while you type it.

Type the commands in steps 5 to 8 in this window.

## 5. Let the server read this project

The project is private, so the server needs its own key. This one can only read this project.

1. Create the key:

   ```
   ssh-keygen -t ed25519 -N "" -f ~/.ssh/meal_planner
   ```

2. Show the public half, and copy the whole line it prints:

   ```
   cat ~/.ssh/meal_planner.pub
   ```

3. On GitHub, open this project, then **Settings**, **Deploy keys**, **Add deploy key**. Paste the line, call it "DreamHost", and leave **Allow write access** unticked.

4. Download the project:

   ```
   cd ~
   git clone -c core.sshCommand="ssh -i ~/.ssh/meal_planner -o IdentitiesOnly=yes" git@github.com:raydenuni/weekly-meal-planner.git
   ```

   If it asks about GitHub's fingerprint, check that it is `SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU`, then type `yes`.

## 6. Enter the database details

```
cd ~/weekly-meal-planner
/usr/local/php83/bin/php bin/configure
```

It asks for the four things from step 2 and checks that they work. It saves them in a private file beside the project, where the website can't show them.

## 7. Publish

```
bin/publish
```

The last line should start with "Published".

## 8. Choose the household password

This is the one password all the adults use to open the app. Use at least 10 characters; a few unrelated words work well. Don't reuse a password from anywhere else.

```
/usr/local/php83/bin/php bin/set-password
```

## 9. Point the website at the app

In the website's settings, [change the web directory](https://help.dreamhost.com/hc/en-us/articles/360041534491-Changing-the-web-directory-assigned-to-a-domain) to this folder inside your user's home folder:

```
weekly-meal-planner/public
```

The `/public` part matters: it keeps everything else in the project off the web.

After a few minutes, check these on your phone, using your own address:

- `https://meals.example.com` asks for the household password and has no security warning. After you sign in, it shows "Database connected".
- `http://meals.example.com`, without the "s", changes to `https://`.
- `https://meals.example.com/config.example.php` says "Page not found" once you're signed in.

## Publishing an update

Log in as in step 4, then:

```
cd ~/weekly-meal-planner
bin/publish
```

Open the website to check that it still works.

## Changing the household password

Do this if someone forgets it, or if a phone is lost: it signs every device out. Log in as in step 4, then:

```
cd ~/weekly-meal-planner
/usr/local/php83/bin/php bin/set-password
```

## If something goes wrong

| What you see | What to do |
| --- | --- |
| "The app isn't set up yet" | Do step 6, then step 8. |
| "The app can't reach its database" | Wait if the hostname is new (up to 4 hours). Otherwise do step 6 again. |
| "PHP 8.3 or newer is needed" | Check that PHP 8.3 is still offered by DreamHost; the project may need an update. |
| "Too many wrong passwords" | Wait 15 minutes, or set a new password as described above. |
| A DreamHost page, or a list of files | Check the web directory in step 9. |
| "The app had a problem" | Look at the website's error log in the DreamHost panel. |
| `bin/publish` stops partway | It's safe to run again. If it stops again, copy the message, but remove any passwords first. |
