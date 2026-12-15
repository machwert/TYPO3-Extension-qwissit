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

..  figure:: /Images/FrontendQuestion.png
    :alt: Content element with a question of the set TCCD 14 LTS: mosaic on the left, question and four answers on the right
    :class: with-shadow

    A practice round of the set "TCCD 14 LTS" (trial, course "Extbase"). Every right answer turns a tile of the mosaic.


..  _features:

Features
========

*   Content element **Qwissit quiz**: one course, a whole set as a list
    of courses, or the exam of a whole set. Tabs "Learning page",
    "Practise" and "Exam" can be switched on and off and put in any
    order.
*   Content element **Qwissit: my progress**: logged-in visitors see
    their results of all Qwissit content elements.
*   Results are stored in TYPO3 (table `tx_qwissit_result`) and shown
    in the backend module :guilabel:`Content > Qwissit`.
*   Frontend users and, if allowed per element, guests. A guest keeps
    the progress by a cookie.
*   Pass mark, time limit and number of questions per element.
*   Works with the page cache: the personal parts are loaded by script.
*   The browser of the visitor talks to your website only. Player,
    fonts, pictures and sounds are delivered through your site under
    `/_qwissit/`.
*   Interface in English, German, Spanish and French. Rounds follow
    the language of the page.
*   PSR-14 event :php:`\Makewert\Qwissit\Event\ResultSavedEvent` for
    points, certificates or other reactions to a result.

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
