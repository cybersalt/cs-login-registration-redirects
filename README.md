# cs-login-registration-redirects

A free Joomla **system plugin** with two redirects you switch on separately. Joomla 5 and 6.

1. **After Registration**: when someone completes the `com_users` registration form, send them to a URL, menu item or article of your choice instead of Joomla's "registration complete" page. No menu item needed.
2. **HikaShop Login**: when a guest opens a HikaShop product or category they aren't allowed to see, HikaShop answers with a 404. This sends them to your login page instead, with `return=` set so they come back to the product after logging in. Does nothing on sites without HikaShop.

It replaces two older Cybersalt plugins, **CS Registration Redirect** (`cs-registration-redirect`) and **CS HikaShop Login Redirect** (`cs-hikashop-login-redirect`). Installing it on a site that has either of them copies their settings across, keeps each redirect on or off as it was, and uninstalls the old plugin.

## Why

- Stock Joomla has no site-wide "after registration" redirect. The only setting is on a registration menu item, which most sites don't have.
- HikaShop answers a guest who may not see a product with a plain 404, so the visitor has no idea they only need to log in.

## Settings

### After Registration tab

| Setting | Default | What it does |
|---|---|---|
| Redirect after registration | No | Switches this redirect on. |
| Destination type | URL | URL, Menu Item or Article. |
| URL / Menu item / Article | `/` | Where to send people. A missing or unpublished target falls back to `/`. |
| Show success message | Yes | Shows a message on the page they land on. |
| Custom message | *(empty)* | Replaces the default *"Account created. Please check your email to activate your account."* |

### HikaShop Login tab

| Setting | Default | What it does |
|---|---|---|
| Redirect guests to login | No | Switches this redirect on. Logged-in users still get the 404. |
| Destination type | Menu Item | Menu Item, URL or Article. Nothing picked, or a missing target, falls back to Joomla's login page. |
| Product pages / Category pages | Yes / Yes | Which HikaShop views to catch. |
| Show notice on login page | Yes | Tells the guest why they were sent there. |
| Custom message | *(empty)* | Replaces the default *"Please log in to view this product."* |

The settings page also has a **File check** line that shows whether every installed file matches the release (see Joomla-Brain `INTEGRITY-CHECK.md`).

## Installation

1. Download the zip from the [product page on cybersalt.com](https://www.cybersalt.com).
2. **System → Install → Extensions** → upload the zip.
3. The plugin switches itself on at first install (an update never switches it back on). Click **Open Plugin Settings** on the success screen and turn on the redirects you want.

## Coming from the old plugins

The installer looks for `plg_system_csregistrationredirect` and `plg_system_cshikashoploginredirect`. For each one it finds, it:

1. copies its settings into the matching tab (`redirect_*`, `show_message`, `custom_message`, and for HikaShop `apply_to_*`),
2. sets that tab's on/off switch to whether the old plugin was enabled,
3. switches the old plugin off and uninstalls it.

Settings are copied once per old plugin (a `migrated_<element>` marker is saved), so a later update never overwrites what you set here.

## Build from source

Needs 7-Zip (`Compress-Archive` does not write valid ZIP directory entries):

```powershell
powershell -ExecutionPolicy Bypass -File build.ps1            # timestamped zip
powershell -ExecutionPolicy Bypass -File build.ps1 -Release   # plus plg_system_csloginregistrationredirects_v{VERSION}.zip
```

The version is read from `csloginregistrationredirects.xml`. The build writes `integrity.json` first. `php tests/check.php` runs the same checks as CI.

## Architecture notes

- **Registration hook:** `onAfterRoute`, matching `option=com_users&view=registration&layout=complete`.
- **HikaShop hook:** `onError`. When HikaShop denies access it throws mid-dispatch, so `onAfterDispatch` and `onAfterRender` never fire; `onError` is the only event with the response not yet sent and the input still showing the `com_hikashop` route. Verified on Joomla 6.1 + HikaShop 6.4.
- **Login `return=`** is the full URL (scheme + host + path + query). Joomla's login model drops a path-only return value because `Uri::isInternal()` compares against `Uri::base()`.
- **Loop guard:** no redirect when the login destination is itself a HikaShop URL or the page we came from.
- **Namespace:** `Cybersalt\Plugin\System\CsLoginRegistrationRedirects`.
- **Updates and changelog:** from cybersalt.com through Joomla's Update Manager (public, free feed).

## License

GNU General Public License version 2 or later. See [`LICENSE`](LICENSE).

## Author

Cybersalt — Tim Davis — support@cybersalt.com — https://cybersalt.com
