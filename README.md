# Product Stock Management - Data Backup

An add-on plugin for the [Product Stock Management System](https://github.com/malaybku/Stock-Management): daily backups of **all plugin data** — every Stock Management table, the shop and e-mail settings and the plugin users — stored **locally and on Google Drive**, with a one-click **restore** and a download/upload workflow to **migrate everything to another site**.

- **Version:** 1.0.3 · **Author:** Malay Karmakar · **Text domain / slug:** `product-stock-management-backup`
- **Requires:** WordPress 6.5+, PHP 8.1+, the Product Stock Management System plugin 1.1.0+

## What gets backed up

| Data | Details |
|---|---|
| Plugin tables | All `{prefix}psm_*` tables: products, categories, customers, suppliers, stock transactions, audit logs, e-mail logs, OTP verifications, import logs. |
| Plugin options | Every `psm_*` option: shop settings (name, logo, GST, signature…), e-mail settings, database version. The add-on's own Drive credentials and runtime-only options (next-report timestamps, retry counters) are excluded. |
| Plugin users | Every WordPress user with a plugin role (Super Admin, Manager, Shop Keeper): login, e-mail, password hash, display name, role and the `psm_created_by` / `psm_disabled` team metadata. |

Nothing else on the site is read or changed. Media files (product images) are not included — they stay in the Media Library; a migrated site re-links to them.

## What the restore does

1. **Safety first:** before touching anything, the add-on creates a `psm-pre-restore-*.zip` backup of the current data and keeps it locally.
2. Every plugin table is emptied and re-filled from the backup **inside one database transaction** — either everything is restored or nothing is.
3. Plugin options are written back.
4. Plugin users are **upserted by e-mail**: existing accounts are updated, missing ones are created with their original password hash (so logins keep working after a migration), roles and team metadata are re-applied. The account performing the restore never has its own password overwritten.

Backups store **JSON rows, not raw SQL**, so a backup from one site restores cleanly onto another site with a different table prefix, MySQL version or newer plugin version.

## Installation

1. Install and activate the Product Stock Management System plugin.
2. Upload `psm-data-backup.zip` in *Plugins → Add New → Upload Plugin* (or unzip into `wp-content/plugins/`), then **Activate**.
3. Open **Stock Management → Backup & Restore**. The page lives at `/wp-admin/admin.php?page=psm-backup`, appears in the plugin's own sidebar (on every Stock Management screen) and in wp-admin under *Stock Management*.

Only WordPress administrators and the **Stock Super Admin** role can open the page or run a backup/restore (capability `psm_manage_backup`), because a backup contains every user's data.

## Daily backups

- Tick **Run automatically every day** in Settings, set the time (site timezone) and save.
- Scheduling uses WP-Cron, the same way as the plugin's daily e-mail report. For exact timing on low-traffic sites, set up a real cron hitting `wp-cron.php` (see the main plugin's documentation).
- **Keep local backups** controls how many zip files are kept in `wp-content/uploads/psm-backups/` (older ones are deleted automatically).

The local folder is protected with an `.htaccess` deny rule and is never web-readable; backups are downloaded through a permission-checked, nonce-verified link.

## Google Drive setup (one time)

The add-on talks to the Drive API directly — no FTP, no third-party service. You need one OAuth "refresh token" from your own Google account:

1. Open [Google Cloud Console](https://console.cloud.google.com/), create a project.
2. **APIs & Services → Library:** enable **Google Drive API**.
3. **APIs & Services → OAuth consent screen:** choose *External*, fill the app name and your e-mail, add the scope `https://www.googleapis.com/auth/drive.file`, and add your Google account under **Test users**.
4. **APIs & Services → Credentials → Create credentials → OAuth client ID** → type *Web application*. Add redirect URI `https://developers.google.com/oauthplayground`.
5. Open [OAuth 2.0 Playground](https://developers.google.com/oauthplayground), click the gear icon, tick **Use your own OAuth credentials** and paste your Client ID and secret.
6. In the scope box enter `https://www.googleapis.com/auth/drive.file`, click **Authorize**, then **Exchange authorization code for tokens** and copy the **refresh token**.
7. Paste Client ID, Client secret and Refresh token into the add-on's Settings, optionally a Drive **folder ID** (from the folder's URL), then click **Test Google Drive connection**. It should report your account's e-mail address.

Notes:

- `drive.file` scope means the add-on can only see and manage files **it created** — it cannot read the rest of your Drive.
- Uploads use a resumable session, so backup size is not limited by request size. Very large backups (> ~100 MB) may need `max_execution_time` raised on the server.
- **Keep Drive backups** prunes old `psm-backup-*.zip` files on Drive the same way the local folder is pruned.

## Migrating to another site

1. On the old site: **Backup now** (or take the newest daily backup) and **Download** it.
2. On the new site: install and activate **both** plugins.
3. Open **Stock Management → Backup & Restore**, upload the zip, type `RESTORE`, confirm.

All products, stock history, customers, suppliers, settings and plugin users appear on the new site with the same IDs, so product ↔ category ↔ transaction links stay intact.

## Security

- One capability (`psm_manage_backup`) gates the page and every form; each form carries a nonce; downloads and restores are server-side checked again.
- Restore requires the typed word `RESTORE`, mirroring the main plugin's inventory-reset protection.
- Every restore and manual backup is written to the main plugin's audit log.
- The backup zip contains password hashes and is treated as a secret: stored in a denied folder, served only through a capability-checked download, and uploaded only to your own Google Drive.

## Known limits

- Single-site installs (same as the main plugin; not tested on multisite).
- The restore runs row by row; sites with millions of stock transactions may need `max_execution_time` raised.
- If the backup was taken on a newer plugin version than the target site, update the main plugin on the target site first — restoring re-creates the current schema and ignores columns the older version does not have.

## Changelog

**1.0.7**
- Fixed: in the main plugin's front-end app, saving settings (and every other action: run backup, Drive test, delete, restore) redirected to the wp-admin backend. The redirect URL is now built so the app's URL rewriter recognizes it: front-end actions return to the app page (`?psm_page=psm-backup&psm_bk_msg=…`) with the message shown under the button, while wp-admin actions still return to wp-admin as before.

**1.0.6**
- Fixed: feedback messages ("Settings saved.", "Backup created.", Drive and restore results) appeared in a detached box at the very top of the screen. Each message now appears directly under the button that triggered it — "Settings saved." under *Save settings*, Drive results under *Test Google Drive connection*, backup results under *Backup now*, delete results under the backups table and restore results under *Restore from backup*. Works in wp-admin and inside the main plugin's front-end app.

**1.0.5**
- Fixed: when the add-on was activated before the main plugin (so its menu registration ran first), WordPress computed the page hook before the parent menu existed. The *Backup & Restore* menu item then linked to a broken URL (`wp-admin/psm-backup` — visible on hover) and opening `admin.php?page=psm-backup` showed "The requested page does not exist." The screen is now registered after the main plugin's menu (priority 20), so the URL is correct and the page loads in every activation order.

**1.0.4**
- Fixed: opening a URL such as `wp-admin/psm-backup` (with or without `admin.php?page=`) showed the theme's 404 page — "This page doesn't seem to exist." / "The requested page does not exist." — both on the front end and when pasted after the site address. The screen only exists at `wp-admin/admin.php?page=psm-backup`; the add-on now catches every `psm-backup` pretty URL and redirects it to the real screen (logged-out visitors go to the login form first). The correct URL was never broken, but it is now impossible to land on a 404 when using the short form.

**1.0.3**
- Fixed: on the main plugin's front-end app the *Backup & Restore* menu item showed "This page is not available." — the app now renders the add-on's own screen inside its shell (topbar and sidebar come from the app; the screen provides Backup now, the backup list with download/delete, the RESTORE form and all settings). Requires the main plugin 1.2.0+.

**1.0.2**
- **Backup & Restore** now appears in the main plugin's new front-end app menu as well: on a site using the `[psm_frontend]` page, managers see and can run backups without visiting wp-admin.

**1.0.1**
- Fixed: the Backup & Restore screen was invisible from inside the Stock Management UI (the plugin's sidebar only listed its own pages), so the page could only be reached by guessing a URL like `wp-admin/psm-backup`, which 404s. The screen is now rendered inside the plugin's Bootstrap shell with sidebar navigation, and a **Backup & Restore** link is added to the plugin sidebar on every Stock Management screen.
- The `psm_manage_backup` capability is now granted on `init` (before wp-admin builds its menu), so the menu item is present on the first request after installing or after a role re-registration.

**1.0.0**
- First release: manual and daily backups, local storage with retention, Google Drive upload with retention, restore with typed confirmation and automatic pre-restore safety backup, site-to-site migration, audit-log integration.
