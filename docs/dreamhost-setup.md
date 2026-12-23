# Putting the app on DreamHost

You do steps 1 to 9 once. After that, publishing an update is [one command](#publishing-an-update). To load your recipes, also follow [Connecting Google Drive](#connecting-google-drive).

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

- `https://meals.example.com` asks for the household password and has no security warning. After you sign in, it asks for your time zone. Check the suggestion, then choose **Use this time zone**. You then see "Next week" with its seven days, which stay empty until you add quick meals or load your recipes.
- If it says "The app can't reach its database" instead, wait a few minutes and reload. If that doesn't help, repeat step 6.
- `http://meals.example.com`, without the "s", changes to `https://`.
- `https://meals.example.com/config.example.php` says "Page not found" once you're signed in.

## Connecting Google Drive

The app reads recipes from one folder in your Google Drive. It does this with a **service account**: a separate Google identity for the app, with its own address and its own key file. The app only ever asks Google for permission to view, and it can only see what you share with that address. Share nothing else with it.

Do this once, on a computer. The website must already be working. Google changes its pages from time to time, so a button may have a slightly different name from the one here.

**The key file works like a password.** Never put it in a chat, an email, Google Drive or this project.

### A. Create the app's Google account

1. Open the [Google Cloud console](https://console.cloud.google.com) and sign in with your Google account. Accept the terms if it asks. You shouldn't need to add a payment card; if Google insists on one, stop and ask.
2. Open the list of projects at the top of the page and choose **New project**. Call it "Meal planner" and create it. Make sure the top of the page shows this project before you continue.
3. Open the menu, then **APIs & Services**, **Library**. Find **Google Drive API**, open it and click **Enable**.
4. Open the menu, then **IAM & Admin**, **Service Accounts**. Click **Create service account**.
5. Name it `meal-planner` and continue. Skip the optional steps about roles and access: it needs none. Click **Done**.
6. Copy its **email** from the list. It ends with `.iam.gserviceaccount.com`.

### B. Share the recipe folder

1. In [Google Drive](https://drive.google.com), select the "Recipes" folder and click **Share**.
2. Paste the email you copied. Change its role to **Viewer**, because Drive may suggest a different one.
3. Untick **Notify people**, then click **Share** (or **Send**).
4. Open the folder and keep its page open. You need the address from your browser in part D.

The app loads each Google Doc, PDF and Word file (.docx) that is directly inside this folder. It skips folders within it, shortcuts, photos and older Word files (.doc). Put one recipe in each file. If a PDF has two, make a copy of it in Drive, name each file after one of the recipes, and remove the other one's ingredients when you review. A scanned PDF is loaded without its text, so you type in its ingredients when you review it. The folder must be in someone's My Drive, not in a shared drive.

### C. Get the key file

1. Back in the Google Cloud console, on the **Service Accounts** page, click the account's email.
2. Open the **Keys** tab. Click **Add key**, then **Create new key**. Choose **JSON** and click **Create**.
3. A file ending in `.json` downloads. Google only gives you this file once. Rename it `drive-key.json` and leave it in your Downloads folder.

If Google says that creating keys is disabled, your Google account belongs to an organization that blocks them. Its administrator needs to allow it for this project.

### D. Give the key to the app

1. Open a new **Terminal** or **PowerShell** window on your computer. Don't log in to the server in this one. Copy the file to the server, using your own username and server name:

   ```
   scp Downloads/drive-key.json username@server-name.dreamhost.com:
   ```

   The colon at the end matters. If it can't find the file, use the folder where your browser saved it.

2. In a window that is logged in to the server, as in step 4 above, type:

   ```
   cd ~/weekly-meal-planner
   /usr/local/php83/bin/php bin/connect-drive ~/drive-key.json
   ```

3. When it asks, paste the address of the recipe folder. It looks like `https://drive.google.com/drive/folders/` followed by letters and numbers.

   It checks that it can see the folder and says how many recipes it found. It then saves the key in the same private file as the database details and deletes the copy you uploaded.

4. Delete `drive-key.json` from your computer, and empty the trash or recycle bin.

Open the app, choose **Recipes** and tap **Refresh from Google Drive**. With a lot of recipes, the first load may ask you to refresh again to get the rest. It carries on where it stopped, so keep going until the message is gone.

### Changing the folder or the key

- **A different folder:** share it as in part B, then run the command in part D without `~/drive-key.json`.
- **If the key may have been seen by someone else:** on the **Keys** tab, delete the old key. Then do parts C and D again.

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
| "Google Drive isn't connected yet" | Follow [Connecting Google Drive](#connecting-google-drive). |
| "The Google Drive API isn't turned on" | Do part A, step 3, and check that the right project is showing. Wait a few minutes, then refresh. |
| "The app can't see the recipe folder" | Do part B again. |
| "Google didn't accept the app's key" | Do parts C and D again. |
| "There are no recipes in the Google Drive folder" | The recipes are kept as they were. Put the files back directly in the folder, or do part D again if the folder is a new one. |
| "These documents couldn't be read" | Open each one in Google Drive to check it. A very large file can't be loaded; the limit is 10 MB. |
| "The app can't reach its database" | Wait if the hostname is new (up to 4 hours). Otherwise do step 6 again. |
| "PHP 8.3 or newer is needed" | Check that PHP 8.3 is still offered by DreamHost; the project may need an update. |
| "Too many wrong passwords" | Wait 15 minutes, or set a new password as described above. |
| A DreamHost page, or a list of files | Check the web directory in step 9. |
| "The app had a problem" | Look at the website's error log in the DreamHost panel. |
| `bin/publish` stops partway | It's safe to run again. If it stops again, copy the message, but remove any passwords first. |
