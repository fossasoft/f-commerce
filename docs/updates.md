# Updates

**PHP requirement.** Upgrade both the web server and command-line PHP to 8.5 or newer before installing a release with this requirement. Older versions of the updater may copy the new files before checking the PHP version.

f-commerce updates itself from its [GitHub releases](https://github.com/fossasoft/f-commerce/releases). Go to System > Maintenance > Updates.

## What an update changes

**Replaced:** the f-commerce core: `admin/` (even if you renamed it), `catalog/`, `system/` (not `system/storage/`), the built-in extension `extension/fcommerce/`, the Composer libraries in `storage/vendor/`, and `index.php`, `cron.php`, `error.html` and `.htaccess.txt` in the shop folder.

**Never touched:** `config.php`, `admin/config.php`, `.htaccess`, `robots.txt`, `php.ini`, your plugins and themes in `extension/`, `image/catalog/` and the image cache, uploads, downloads, logs, sessions, settings and everything in the database except the changes a new version needs. The `install/` folder is never copied back.

Plugins and themes update on their own, from Extensions > Installer. See [extensions](extensions.md#update-an-extension). Before an update to a new main version, such as 4.0, the page names the installed extensions that were not tested with it.

## Update

1. Make a database backup in System > Maintenance > Backup / Restore. Updates back up files, not the database.
2. Open System > Maintenance > Updates and press **Check now**. You see the new version, its notes, and whether the release is signed and has a checksum.
3. Tick that you have a database backup and press **Update to x.y.z**.

The update runs in five steps, each in its own request, so slow hosting does not time out:

| Step | What happens |
|---|---|
| Download | Checks the release signature first, then downloads the zip and checks its SHA-256 against the signed checksum. A file that does not match is deleted. A release without a signature or a checksum cannot be installed. |
| Unpack and check | Unpacks to `storage/update/`, checks the release version and its declared minimum PHP version, refuses unsafe paths, and checks that the web server can write every file it will replace. It also lists core files that were changed on your shop. |
| Back up | Saves every file that will be replaced or removed to `storage/update/backup/f-commerce-<version>-<date>.zip`. Turns on maintenance mode. |
| Copy | Copies the new files. Each file is written next to the old one and then renamed, so no visitor gets half a file. Removes files that older versions had and this one does not, but only when they are unchanged. |
| Finish | Runs on the new code: adds new database tables, columns and indexes, runs the version's upgrade scripts, clears the caches and turns maintenance mode off. |

If a step fails before files are copied, nothing has changed and the update is thrown away. If it fails after, the page offers to finish the update, and the backup is there to restore.

From the command line, `php fc core check-update` and `php fc core update` do the same, and `php fc core verify-checksums` compares your core files with the release. See [command line](cli.md#core-version-and-updates).

## Restore a backup

The Backups table lists the backups updates made. **Restore** puts back the files of that version and removes the files the update added. You can also download a backup or delete it.

Database changes stay after a restore. They only add tables, columns and indexes, so the older code works with them.

## Settings

| Setting | |
|---|---|
| Check for updates | On by default. Checks at most twice a day and shows a notice on the dashboard. Turn it off if your server must not contact GitHub. |
| Release source | The GitHub repository to follow, as `owner/repository`. Empty means the official `fossasoft/f-commerce`. Point it at your own fork to ship your own builds. |
| Release signing key | Only for another release source: its Ed25519 public key, in base64. With a key, that source's releases must be signed with it. Without one, they are checked against their SHA-256 only. The official releases always use the key built into f-commerce. |

The update needs the PHP extensions curl, zip and sodium, and a server that may connect to `api.github.com` and `github.com`.

## Update by hand

When your server cannot reach GitHub:

1. Back up the database and the shop files.
2. Download the new zip, its `.sha256` and its `.sig`, and check them (see [Signed releases](#signed-releases)).
3. Upload the contents of the `f-commerce` folder over your shop, but leave out `install/`, `config.php`, `admin/config.php` and `image/catalog/`. If you renamed `admin/`, copy the new `admin/` into your renamed folder.
4. Open System > Maintenance > Updates and press **Update the database**. It adds what the new version needs and runs its upgrade scripts. It is safe to press more than once.

## Signed releases

From 1.5.0 every release is signed with the f-commerce release key (Ed25519). Next to the zip and its `.sha256`, each release has a `.sig` file: the signature of three lines, `f-commerce`, the version and the zip's SHA-256. The updater checks it with the public key built into `admin/model/tool/update.php`, so a zip changed on GitHub or on the way, or an older release offered as a new one, is refused.

The public key:

```
-----BEGIN PUBLIC KEY-----
MCowBQYDK2VwAyEAEvL6pLl7xDaN3yv1/ClwShX0d3SygGC95LFoAhCKn18=
-----END PUBLIC KEY-----
```

To check a download by hand, save the key as `f-commerce.pem` and run, for version `x.y.z`:

```sh
sha256sum -c f-commerce-x.y.z.zip.sha256
printf 'f-commerce\nx.y.z\n%s\n' "$(cut -d' ' -f1 f-commerce-x.y.z.zip.sha256)" > signed.txt
base64 -d f-commerce-x.y.z.zip.sig > signature.bin
openssl pkeyutl -verify -pubin -inkey f-commerce.pem -rawin -in signed.txt -sigfile signature.bin
```

The last command prints `Signature Verified Successfully`. Shops on 1.4.0 or older update to 1.5.0 without the check, because their updater does not know about it yet. From then on every update is checked.

## Your own changes

Changes to core files are lost when a new version replaces them (the backup keeps them). Put changes where updates do not reach: an [extension](extensions.md), a modification, a template edit in Design > Theme Editor, or the [theme builder](theme-builder.md).
