..  _known-problems:

==============
Known problems
==============

The content element shows nothing on the website
    The set was deleted or hidden, or the site is not connected (Qwissit
    sets). Logged-in editors see the reason ("Set not found.") on the
    page; visitors see nothing.

"Start round" does nothing or the player stays empty
    Requests under `_qwissit/` do not reach TYPO3. In the developer
    tools of the browser (tab "Network"), look at the requests to
    `_qwissit/`: a 404 page of the web server (not of TYPO3) means a rule
    for static files catches them, see :ref:`requirements-server`.
    :guilabel:`Check connection` in the module tests whether the proxy
    delivers player, fonts and pictures.

"Qwissit cannot be reached from this server."
    The web server cannot open `https://www.qwissit.com` – a firewall or
    a missing proxy setting. TYPO3 uses the proxy of
    `$GLOBALS['TYPO3_CONF_VARS']['HTTP']['proxy']`.

"Start round" works on one domain, not on another
    The player runs only under the addresses the site reported to
    Qwissit. Open :guilabel:`Settings`: if the box :guilabel:`Addresses
    of this site changed` is there, report the addresses again (see
    :ref:`addresses`). Versions before 2.3.0 reported only the base of
    the site.

The module asks to update the addresses on a staging system
    The staging system has a copy of the database and so the connection
    of the website. Do not confirm there; a copy is an installation of
    its own (see :ref:`addresses`).

"Qwissit refuses the signature of this site. Connect again."
    The key of the site is no longer valid, for example after copying
    the database to another system. Connect again; running licences of
    the site come back.

A result is missing in the list
    The tab was closed right after the last answer. The hourly command
    fetches the result (see :ref:`scheduler`).

Guests cannot start a round
    The element does not allow guests (tab :guilabel:`Who plays`), or
    too many new guests came from the same address within an hour.

A translation of an own set cannot be created
    The folder of the set is not translated into this language yet, see
    :ref:`own-sets-translate`.

Changes to questions are not visible
    Pages are emptied from the page cache when questions are saved in
    the backend. After an import into the database by other means, flush
    the caches.
