..  _changelog:

=========
Changelog
=========

Two lines with the same features: 2.x for TYPO3 12.4–14, 1.x for TYPO3
11.5 (2.1.0 = 1.1.0).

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
