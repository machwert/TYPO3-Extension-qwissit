..  _installation:

============
Installation
============

..  _installation-composer:

Composer mode
=============

..  code-block:: bash

    composer require makewert/qwissit
    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush

Composer picks the line that fits your TYPO3 version (2.x for TYPO3
12.4–14, 1.x for TYPO3 11.5).

..  _installation-classic:

Classic mode
============

Download the ZIP file of the extension from
`www.qwissit.com/en/typo3-extension/ <https://www.qwissit.com/en/typo3-extension/>`__
(one file for TYPO3 12.4–14, one for TYPO3 11.5) and upload it with the
module :guilabel:`Admin Tools > Extensions` (Extension Manager). The
database tables are created during the installation.

..  _installation-after:

After the installation
======================

#.  Open the module :guilabel:`Content > Qwissit` as an administrator.
#.  For Qwissit sets: connect the site, see :ref:`connect`. For own sets
    only, no connection is needed.
#.  Plan the command `qwissit:sync-results` hourly, see
    :ref:`scheduler`.
#.  Add the text for your privacy policy, see :ref:`privacy`.

..  _scheduler:

Hourly command
==============

The command `qwissit:sync-results` should run once an hour. It

*   fetches results the browser could not save (for example when the
    tab was closed right after the last answer),
*   scores exams of own sets whose time ran out,
*   sends deletions that are still waiting for Qwissit,
*   removes unfinished rounds of own sets older than 30 days.

With the Scheduler: create a task :guilabel:`Execute console commands`,
choose `qwissit:sync-results`, frequency `3600` seconds.

Or with cron:

..  code-block:: bash

    15 * * * * /path/to/project/vendor/bin/typo3 qwissit:sync-results

The module shows a note as long as the command has never run.

..  _requirements-server:

Web server, caches and proxies
==============================

Outgoing connection
    For Qwissit sets the web server must reach `https://www.qwissit.com`
    by HTTPS (port 443). The visitor's browser does not.

Requests under `/_qwissit/`
    The extension answers these requests in a middleware. They lie
    below the base of every site language (for example `/_qwissit/` and
    `/de/_qwissit/`). They must
    reach TYPO3's `index.php`. The standard `.htaccess` of TYPO3 and the
    usual nginx rule `try_files $uri $uri/ /index.php$is_args$args;` do
    this.

    If your nginx configuration has its own `location` blocks for static
    files (for example `~* \.(mp3|woff2|svg|png)$` with long expiry
    times), these must fall back to `index.php` as well, or exclude
    `/_qwissit/`:

    ..  code-block:: nginx

        location ~* \.(mp3|woff2|svg|png|jpg)$ {
            try_files $uri /index.php$is_args$args;
            expires 30d;
        }

Static file cache and reverse proxies
    Answers under `/_qwissit/api/` are personal and sent with
    `Cache-Control: no-store`. Do not cache them in EXT:staticfilecache,
    Varnish or a CDN. With EXT:staticfilecache, add `/_qwissit/` to the
    excluded paths.

Page cache
    Pages with Qwissit content elements can stay in the page cache. The
    personal parts (progress, running round) come by script after the
    page has loaded.

Content Security Policy
    The player runs in a sandboxed `iframe` loaded from your own site
    (`frame-src 'self'`). Scripts, styles, fonts, pictures and sounds
    come from your site as well: no external host has to be allowed.
