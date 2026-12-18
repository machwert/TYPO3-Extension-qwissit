..  _changelog:

=========
Changelog
=========

Two lines with the same features: 2.x for TYPO3 12.4–14, 1.x for TYPO3
11.5 (2.1.0 = 1.1.0).

2.5.2 / 1.5.2
=============

Released on 18 December 2026.

*   Start screen of an exam with :guilabel:`After the exam` set to "only
    the questions answered right" or "no questions": the text no longer
    says first that everything is shown at the end and then the opposite.
    One sentence names what the learner will see.
*   Exams of own sets tell nothing before their end: the answers of the
    player no longer carry which questions were answered right, and the
    answers of an exam count for the progress when it is over, not while
    it runs. Exams of Qwissit sets already work like this.
*   Audio of the learning pages: a visitor makes the site fetch at most
    40 files per hour from Qwissit (kept files are always sent), the
    folder :file:`var/qwissit-audio` keeps at most 300 MB and a file is
    at most 32 MB (see :ref:`limits`).
*   Title of the extension: "Qwissit – learning quiz", so that a search
    for "quiz" in the TER finds it.

2.5.1 / 1.5.1
=============

Released on 18 December 2026.

*   The colours moved from the extension configuration to
    :guilabel:`Settings > Display > Colours`, per site; colours set
    before are kept (see :ref:`extension-configuration`).
*   New field :guilabel:`After the exam` of the element: all questions
    with their answers, only the ones answered right, or none (see
    :ref:`editor`).
*   :guilabel:`Data of a person` is a list now: all frontend users with
    results, with a search field; a click shows the results of the
    person. Deleting asks first. A name or an e-mail address no longer
    appears in an address (see :ref:`privacy-person`).
*   The text for the privacy policy moved to :guilabel:`Settings`.

2.5.0 / 1.5.0
=============

Released on 18 December 2026.

*   Area :guilabel:`Results` with charts: people and rounds over time,
    levels, most played content and shares, per day, week, month or year
    (see :ref:`results`).
*   :guilabel:`Settings > Display`: the full-screen button can be
    switched off, a hex field next to the colour picker, the link to
    qwissit.com is off by default (see :ref:`display`).
*   Security review: access through parent pages, workspaces and sites,
    signed guest cookie, proxy with its own content type, rights for the
    import, names of frontend users only with the right to read them
    (details in `CHANGELOG.md`).
*   Illustrated guide on qwissit.com, linked on the start page of this
    documentation.

*   :guilabel:`Open in a window of its own` (off by default): a round
    opens in a window over the page and is played there to the end
    (see :ref:`display` and :ref:`quiz-display`).
*   :guilabel:`Display on the page`: Standard or Buttons, one button per
    level and for the exam, each opening its round in the window.

2.4.0 / 1.4.0
=============

Released on 17 December 2026.

*   Backend module: the area "Own sets" becomes :guilabel:`Sets` with the
    tabs :guilabel:`In use` and :guilabel:`Add` (see :ref:`sets`): own
    sets and sets of Qwissit with their pages and languages, licence
    state, :guilabel:`Put on a new page`, translating a page or an own set
    with one click, copy and delete of own sets. Import has a view of its
    own.
*   Content elements use the content rendering of the site: frame,
    spacing and header (palette "Headers") can be chosen, the header
    shows in the frontend.
*   Set field of the element: categories and sets sorted A–Z, a search
    field, a hint with :guilabel:`Get a licence` for a trial (admins).
    Choosing another set empties the course.
*   Learning page off by default (element and own set).
*   Editors can try a Qwissit element on a hidden page they may edit.
*   Module icon in the style of the logo.

2.3.0 / 1.3.0
=============

Released on 17 December 2026.

*   Languages under domains of their own: connecting reports the
    domains of all languages of the site, and a round starts with the
    address of its page. The player runs on every language domain; one
    licence holds for all of them (see :ref:`addresses`).
*   Settings: says what a licence applies to. If the addresses of the
    site changed, a box offers to report them again after a
    confirmation – never by itself, so a staging copy leaves the website
    alone.
*   Renamed site identifier: the site finds its connection again by its
    address (see :ref:`renamed-site`).

*   Import of own sets: a JSON in another language than the default
    language of the site (for example a German WordPress set on an English
    site) gave its texts to the default language and dropped the
    translation into it. Now the texts in the default language become the
    originals and the language of the file a translation. Without such a
    translation the preview warns; for a CSV it names the language the
    texts go into.

2.2.1 / 1.2.1
=============

Released on 16 December 2026.

*   Colours: the main colour (circles of the courses, chosen level) is
    empty by default the colour of the set of the element, no longer a
    darker tone of the accent colour.

2.2.0 / 1.2.0
=============

Released on 16 December 2026.

*   Security: the proxy passes only the known fields of a round's call
    on, each sanitized; anything else is dropped.
*   Colours: main colour empty by default (the accent colour 50 %
    darker), new setting :confval:`tileColor <ext-tileColor>`
    (empty = the colour of each set); chosen level in the tile colour
    of the set, light full-screen button.
*   On a phone the element reaches from edge to edge; mosaic preview
    320 px.
*   Player: current tile in the accent colour, side by side from
    680 px.
*   Module: the tab "Connection and licences" is now "Settings".

2.1.0 / 1.1.0
=============

Released on 15 December 2026.

Own sets: quizzes that run on this website without Qwissit.

*   Records set → course → question → answer in any folder of the page
    tree, with the normal rights and the translation of TYPO3.
*   Incomplete questions are marked and left out of rounds, learning
    page and counts.
*   Content element "Qwissit quiz": choice between Qwissit sets and own
    sets. A course has a learning page of any content elements.
*   Rounds, results, "My progress" and learning page of own sets in
    TYPO3 itself, also on a site that was never connected to Qwissit.
*   Backend module, area "Own sets": list with translation state, import
    of CSV and JSON (also from the WordPress plugin), export as JSON or
    CSV, template.
*   The language of a round follows the language of the page.
*   Disconnect keeps the data of the learners at Qwissit for 30 days;
    connecting again within that time carries on. "Disconnect and
    delete now" deletes at once.

2.0.0 / 1.0.0
=============

Qwissit sets on a TYPO3 website.

*   Connect a site in the backend module; licences by purchase, key or
    link; extend, disconnect, move licences.
*   Content elements "Qwissit quiz" and "Qwissit: my progress"; the
    player runs through the site (`/_qwissit/`).
*   Results in TYPO3, :php:`ResultSavedEvent`, command
    `qwissit:sync-results`, data of a person.
*   Works with the page cache.
