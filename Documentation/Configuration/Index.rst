..  _configuration:

=============
Configuration
=============

Everything is set in the backend module :guilabel:`Content > Qwissit`
(in TYPO3 11 to 13 the module group is called :guilabel:`Web`). It has
four areas:

*   :guilabel:`Results` and :guilabel:`Sets` (see :ref:`sets`) – for
    editors, limited to the pages and folders they may access,
*   :guilabel:`Settings` (connection, licences and display) and
    :guilabel:`Data of a person` – for administrators only.

Every site of the TYPO3 instance (module :guilabel:`Site Management`) is
connected and configured on its own. With several sites, choose the
site at the top of the module.

..  _connect:

Connect a site with Qwissit
===========================

Needed for Qwissit sets only.

#.  Open :guilabel:`Content > Qwissit > Settings`.
#.  Read the licence terms and the privacy policy (linked in the module).
#.  Click :guilabel:`Connect with Qwissit`.

..  figure:: /Images/BackendModuleConnection.png
    :alt: Backend module Qwissit, area Settings: connected site, list of licences, field for a licence key
    :class: with-shadow

    The area :guilabel:`Settings` of a connected site: a set with a running trial and a field for a licence key.

The site gets a key of its own; all later calls of your server to
Qwissit are signed with it. :guilabel:`Check connection` tests the
signature and whether the proxy delivers player, fonts and pictures.

The site address comes from the site configuration. If the base of the
site is only a path (for example `/`), the extension adds the host of
the current request.

..  _addresses:

Languages under domains of their own
------------------------------------

A licence applies to all pages of the site, also to languages with a
domain of their own (for example `example.com` and `example.de`).
Connecting reports the base of the site and the domains of all its
languages to Qwissit; the player runs only under these addresses.
Languages under a path of the same domain (`/de/`) need nothing.

If the addresses change later – a new language with its own domain, or
the website moves to another domain – the area :guilabel:`Settings`
shows the reported and the current addresses. :guilabel:`Update
addresses at Qwissit` reports them again after a confirmation. Licences,
rounds and progress stay with the connection.

The extension never reports addresses by itself: a copy of the website
(staging, test) with a copy of the database shows the box too. Leave it
there – a copy is an installation of its own, and reporting from it
would move the website's licences to the copy's address.

..  _renamed-site:

Renamed site identifier
-----------------------

The connection belongs to the identifier of the site. After renaming
it, the extension finds the connection again by the address of the site
and keeps using it, with its licences and the pseudonyms of the
learners. If several former connections have this address, the area
:guilabel:`Settings` lists them under :guilabel:`Earlier connections of
this address`; :guilabel:`Take over this connection` chooses one.

..  _licences:

Licences
========

Free sets need no licence. Paid sets run as a trial (a few questions)
until the site has a licence for them. A licence is for everyone on this
website, with no limit on the number of people, and for all its pages
and languages (see :ref:`addresses`). Every other site in
:guilabel:`Site Management` is a website of its own with its own
licences. A licence runs for a fixed term and ends by itself.

Get a licence
    :guilabel:`Get a licence` opens the purchase page of Qwissit in the
    same window. After paying you come back to the module; the licence
    shows up within a minute.

Licence key
    A key (for example from an invoice or a partner) is entered under
    :guilabel:`Licence key` and redeemed with :guilabel:`Redeem`. If the
    set has a running licence already, the module asks whether the key
    should extend it.

Renew
    From 30 days before the end (7 days for a licence of one month) a
    licence can be renewed in the list.

Pages with Qwissit content elements are removed from the page cache when
the licence state changes, so that visitors see the full set at once.

..  _disconnect:

Disconnect
==========

:guilabel:`Disconnect` removes the connection. A dialog offers two ways
(:guilabel:`Cancel` has the focus):

:guilabel:`Disconnect (keep data for 30 days)`
    Qwissit keeps the rounds and progress of all learners of this site
    for 30 days and deletes them then. If the site connects again within
    that time, everyone carries on where they were. The connection page
    shows until when the data is kept.

:guilabel:`Disconnect and delete now`
    Qwissit deletes rounds and progress at once. This cannot be undone.

Either way, results saved on your website stay, and running licences are
kept: when the site connects again, they come back. Persons deleted
while the site is disconnected are sent to Qwissit right after it
connects again.

If Qwissit has blocked a site, the module says so and shows a contact
address. Rounds of Qwissit sets do not start then; own sets keep
working.

..  _display:

Display
=======

In :guilabel:`Content > Qwissit > Settings`, per site:

Background
    White, transparent (the background of the page shows through) or a
    colour of your own: choose it with the colour picker or type its hex
    value into the field next to it (`#f5f0e8`, `f5f0e8` or `#abc`).
    Boxes with questions and answers stay lightly tinted and the text
    stays dark: choose a light colour.

Link to Qwissit.com
    A small link "Qwissit.com" at the bottom right below the content
    elements with Qwissit sets. Off by default; after connecting, the
    module asks once whether to show it. Visitors see where the
    questions come from; the link opens www.qwissit.com in a new tab.

Full-screen button
    :guilabel:`Show the full-screen button on the Qwissit content
    elements`, on by default. Switched off, quiz and set elements show
    no :guilabel:`Full screen` button.

Login page for guests
    Uid of the page with your login form. Visitors who are not logged in
    get a link to it. A content element can name a login page of its
    own.

Open in a window of its own
    Off by default. On: a round opens in a window over the page and is
    played there to the end, with its result and :guilabel:`New round`.
    Closing the window (× or :kbd:`Escape`) leads back to the same place
    on the page, which then shows the new standing.

Display on the page
    :guilabel:`Standard` shows tabs, levels and the mosaic.
    :guilabel:`Buttons` shows one button per level (Easy, Medium, Hard)
    and for the exam; each opens its round in the window. In a set
    element the list of courses stays, each row with its buttons.

Both apply to all Qwissit content elements of the site; a content
element can choose otherwise in its tab :guilabel:`Display` (see
:ref:`quiz-display`).

..  figure:: /Images/BackendModuleDisplay.png
    :alt: Settings, box Display: check boxes for the link to qwissit.com, the full-screen button and Open in a window of its own, the choice Display on the page, the background with colour picker and hex field, the three colours, and the login page for guests
    :class: with-shadow

    :guilabel:`Settings > Display` of a site.

..  _extension-configuration:

Colours
=======

:guilabel:`Content > Qwissit > Settings > Display`, part
:guilabel:`Colours`, per site. Each colour has a colour picker and a
field for the hex value; an empty field means the standard.

Until 2.5.0 / 1.5.0 the colours were in the extension configuration,
for the whole instance. A site that has not saved its colours in the
module yet keeps those values: the module shows them, and
:guilabel:`Save` takes them over. From then on only the setting of the
site counts.

..  confval:: Accent colour
    :name: ext-accentColor
    :type: color
    :default: #e8b04b

    Buttons "Start round" and "New round", the active tab, the circle of
    a passed course.

..  confval:: Main colour
    :name: ext-mainColor
    :type: color
    :default: (empty)

    The circles of the courses. Empty: the colour of the set of the element
    (the old default #2a3352 counts as empty).

..  confval:: Tile colour
    :name: ext-tileColor
    :type: color
    :default: (empty)

    The tiles of the mosaics and the board of the player. Empty: the
    colour of each set. The chosen level is shown in this colour.

The text colour on these colours (dark or white) is chosen by the
extension. With the default values no extra CSS is written into the
page.

..  _suggest-set:

Your set is not there?
======================

In :guilabel:`Settings` administrators can suggest a set
to Qwissit – for an exam, a subject or a curriculum. New sets are usually
ready within three working days and then appear in the choice of the
content element. The text, the language and, only if given, an e-mail
address are sent to Qwissit.

..  _limits:

Limits
======

Two limits protect the site from scripts. Both can be changed in
:file:`config/system/additional.php` (TYPO3 11:
:file:`typo3conf/AdditionalConfiguration.php`):

..  code-block:: php

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['guestsPerHour'] = 10;
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] = 40;
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioMaxBytes'] = 314572800;

..  confval:: guestsPerHour
    :name: ext-guestsPerHour
    :type: int
    :default: 10

    New guests per address and hour. 0 = no limit.

..  confval:: audioPerHour
    :name: ext-audioPerHour
    :type: int
    :default: 40

    Audio files of the learning pages the site fetches from Qwissit per
    address and hour. Files the site already keeps are always sent.
    0 = no limit.

..  confval:: audioMaxBytes
    :name: ext-audioMaxBytes
    :type: int
    :default: 314572800

    Bytes of audio kept in :file:`var/qwissit-audio` (300 MB). Beyond
    them the files fetched longest ago are removed; they are fetched
    again when asked for. A single file is at most 32 MB.
