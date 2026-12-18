..  _introduction:

============
Introduction
============

..  _what-it-does:

What does it do?
================

The extension adds learning quizzes to TYPO3. A quiz is a content
element on a page. Visitors read a learning page, practise in rounds
by level (easy, medium, hard) and take an exam. Their progress is shown
as a mosaic: every right answer turns a tile.

There are two kinds of sets:

Qwissit sets
    Question sets made by Qwissit, for example for certifications,
    driving licences for boats, first aid or citizenship tests. Your
    site connects with Qwissit once. Qwissit puts the rounds together
    and scores the answers. Free sets run at once; paid sets run as a
    trial until your site has a licence.

Own sets
    Sets you create yourself as records in TYPO3: set, courses,
    questions, answers. They run on your website only, without Qwissit,
    without a licence and without limits. See :ref:`own-sets`.

Both kinds use the same content element and the same player.

..  tip::
    New here? The illustrated guide on qwissit.com shows every step
    with pictures: :ref:`guide`.

..  figure:: /Images/FrontendQuestion.png
    :alt: Content element with a question of the set TCCD 14 LTS: mosaic on the left, question and four answers on the right
    :class: with-shadow

    A practice round of the set "TCCD 14 LTS" (trial, course "Extbase"). Every right answer turns a tile of the mosaic.


..  _features:

Features
========

On the page
-----------

*   Content element **Qwissit quiz**: one course, a whole set as a list
    of courses, or the exam of a whole set. Tabs "Learning page",
    "Practise" and "Exam" can be switched on and off and put in any
    order (see :ref:`editor`).
*   Content element **Qwissit: my progress**: logged-in visitors see
    their results of all Qwissit content elements.
*   Per element: number of questions, time limit and pass mark of the
    exam, and what the exam shows at its end – all questions with their
    answers, only the ones answered right, or none.
*   Two displays: tabs, levels and mosaic, or one button per level and
    for the exam. A round can open in a window of its own over the
    page; a full-screen button is there as well (see :ref:`display`).
*   Colours of your own per site: accent, main and tile colour, and the
    background (see :ref:`extension-configuration`).
*   Frontend users and, if allowed per element, guests. A guest keeps
    the progress by a cookie.
*   Works with the page cache: the personal parts are loaded by script.
*   Interface in English, German, Spanish and French. Rounds follow
    the language of the page.

In the backend
--------------

*   Results are stored in TYPO3 (table `tx_qwissit_result`). The area
    :guilabel:`Results` of the module :guilabel:`Content > Qwissit`
    shows statistics with charts – people and rounds over time, levels,
    the most played content, shares of guests and of passed rounds, per
    day, week, month or year – and per element every person with the
    best result per level, as a CSV file too (see :ref:`results`).
*   The area :guilabel:`Sets` shows which sets stand on which pages and
    in which languages, puts a set on a new page and translates pages
    (see :ref:`sets`).
*   Own sets as records of TYPO3, with translations, a learning page
    per course, import and export as CSV or JSON (see :ref:`own-sets`).
*   The area :guilabel:`Settings`: connect a site with Qwissit, get and
    renew licences, set the display and the colours, check the
    connection (see :ref:`configuration`).
*   The area :guilabel:`Data of a person`: the frontend users with
    results as a list with a search; show, export or delete what is
    saved of a person (see :ref:`privacy`).

Technically
-----------

*   The browser of the visitor talks to your website only. Player,
    fonts, pictures and sounds are delivered through your site under
    `/_qwissit/`.
*   A console command fetches results of closed tabs every hour.
*   PSR-14 event :php:`\Makewert\Qwissit\Event\ResultSavedEvent` for
    points, certificates or other reactions to a result (see
    :ref:`developer`).

..  figure:: /Images/BackendModuleResults.png
    :alt: Area Results of the backend module: three numbers, a line chart of people and rounds over time, stacked columns of the levels, the most played content and three rings with shares
    :class: with-shadow

    The area "Results" of the module: how much is played, as charts.

..  _guide:

Illustrated guide
=================

A guide for admins and editors, step by step and with pictures, is on
qwissit.com, also as a PDF and with the download of the extension:
`Qwissit for TYPO3 – Guide <https://www.qwissit.com/en/typo3-extension/>`__
(`Deutsch <https://www.qwissit.com/de/typo3-extension/>`__,
`Español <https://www.qwissit.com/es/typo3-extension/>`__,
`Français <https://www.qwissit.com/fr/typo3-extension/>`__).

..  _versions:

Versions
========

There are two lines with the same features:

..  list-table::
    :header-rows: 1

    *   - Extension
        - TYPO3
        - PHP
    *   - 2.x
        - 12.4, 13.4, 14
        - 8.1 or newer
    *   - 1.x
        - 11.5 (from 11.5.30)
        - 8.1 or newer

The numbers match: 2.1.0 and 1.1.0 contain the same features.

..  _data-flow:

What goes to Qwissit?
=====================

Only for Qwissit sets, and only from your web server:

*   a pseudonym per person, made on your website (no name, no e-mail
    address),
*   the rounds played and the answers given,
*   the identifier and address of your site (when connecting).

Own sets send nothing to Qwissit. Details are in :ref:`privacy`.
