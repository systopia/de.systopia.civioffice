# Installation

## Preparations

Install CiviCRM 5.80 or later.

Currently, there are two types of renderers supported:

* [Collabora Online](https://www.collaboraonline.com/)
* [unoconv](https://github.com/unoconv/)

Depending on the renderer type you want to use you need either an instance of
Collabora Online or an installation of unoconv on your server.

Please note that unoconv is deprecated.

### Verifying successful unoconv installation

If `unoconv --version` prints out the unoconv version, your installation was
successful.

### Using LibreOffice directly instead of unoconv

unoconv is no longer maintained and does not work with recent LibreOffice
versions (e.g. `AttributeError: module 'unohelper' has no attribute
'absolutize'`). In this case, the CiviOffice log only shows
`Return code 0 expected, but is 1`.

As a workaround, the extension ships the script
`scripts/soffice-unoconv-wrapper.sh`. It accepts the unoconv options used by
CiviOffice and calls `soffice --headless --convert-to` directly. Only
LibreOffice is needed (e.g. the Debian package `libreoffice-writer`), neither
unoconv nor Python.

1. Copy the script to a location outside the web root and make it executable:
   ```bash
   sudo cp scripts/soffice-unoconv-wrapper.sh /usr/local/bin/
   sudo chmod 755 /usr/local/bin/soffice-unoconv-wrapper.sh
   ```
2. Test it as the web server's user:
   ```bash
   echo test > /tmp/test.txt
   sudo -u www-data /usr/local/bin/soffice-unoconv-wrapper.sh -f pdf -o /tmp/test.pdf /tmp/test.txt
   ```
3. In the renderer configuration, enter
   `/usr/local/bin/soffice-unoconv-wrapper.sh` as path to the unoconv
   executable.

If `soffice` is not in the `PATH` of the web server, set the environment
variable `SOFFICE_BINARY`. To log every call (including the arguments passed by
CiviOffice), set `UNOCONV_WRAPPER_LOG` to a file writable by the web server's
user.

## Installing the extension

This extension needs to be installed manually into CiviCRM. It is not (yet)
available from the built-in extensions catalog.

First, download an official release archive from the release page. Unpack the
archive and move the directory into your extensions directory (e.g.,
`.../civicrm/ext/`). You can find the exact location in your CiviCRM settings (
Administer > System Settings > Directories).

The extension has *Composer* dependencies. Official releases should include them
but if you install the extension from the repository, you will need to manually
run `composer install` or `composer update` within the extension directory.

Next, open the extensions page in the CiviCRM settings (Administer/System
Settings/Extensions). Find the extension CiviOffice in the *Extensions* tab and
click on *Install*. The extension will be set up, including new navigation menu
items.

## Basic configuration steps

- Assign the permission "Access CiviOffice" to user roles as needed.
- In the CiviOffice navigation, go to CiviOffice Settings to set up your
  document stores, renderers and editors.
- The documents used in CiviOffice can be managed under "Upload Documents".
- Optional: Create an activity type such as "Created Document (CiviOffice)"

## Known issues

If the web server's user and the unoconv user are not identical, these
permissions must be set. Otherwise unoconv/libreoffice cannot be used as a
converter in CiviOffice.

## Dependencies and configurations for extended functionalities

- in order to integrate with the Donation Receipts extension, install
  de.systopia.donrec 2.1+ and select the template you want to use for cover
  letters in the extension settings
- to send CiviOffice documents as email attachments, install
  de.systopia.mailattachment 1.0+ and:
  - for contacts and contributions, install de.systopia.mailbatch 2.0+
  - for participants, install de.systopia.eventmessages 1.1+
