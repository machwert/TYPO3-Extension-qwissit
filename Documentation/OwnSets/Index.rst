..  _own-sets:

========
Own sets
========

Own sets are records in a folder of the page tree. They run on your
website only: no connection to Qwissit, no licence, no limits. Rounds,
results and "My progress" work as with Qwissit sets.

..  _own-sets-structure:

Structure
=========

..  code-block:: text

    Set                     name, short name, colour, learning page on/off
    └── Course              name, learning page (content elements)
        └── Question        level, question, explanation, picture
            └── Answer      text, right answer yes/no   (2 to 6 per question)

Every question has a level: easy, medium or hard. The practice rounds
of the content element use these levels; the exam mixes them.

..  _own-sets-create:

Create a set
============

#.  Create a folder in the page tree (page type :guilabel:`Folder`) or use
    an existing one on which you may edit content.
#.  Open :guilabel:`Content > Qwissit > Own sets`, choose the folder and
    enter the name under :guilabel:`Create a new set`. Or create a record
    :guilabel:`Qwissit: own set` in the folder with the
    :guilabel:`List` module (:guilabel:`Records` in TYPO3 14).
#.  In the form of the set add courses; in a course add questions; in a
    question add the answers and mark the right ones.
#.  Save. Then choose the set in a :ref:`Qwissit quiz <content-element-quiz>`
    content element.

..  figure:: /Images/BackendOwnSet.png
    :alt: Form of an own set: name House rules, short name, colour, learning page switch and the course Fire safety as inline record
    :class: with-shadow

    An own set with its first course.

..  confval:: Short name
    :name: own-set-slug
    :type: string

    Letters, digits and dashes, for example `house-rules`. Names the files
    of the export.

..  confval:: Learning page (set)
    :name: own-set-learning-page
    :type: boolean

    Off: no content element of this set shows the tab "Learning page".

..  confval:: Learning page (course)
    :name: own-course-content
    :type: inline (tt_content)

    Any content elements – text, images, tables – shown in the tab
    "Learning page" like the other content of the site. A course without
    content elements has no learning page tab.

..  confval:: Answers
    :name: own-question-answers
    :type: inline

    2 to 6 answers, at least one of them right. With several right ones
    the player asks for all of them.

..  confval:: Picture / Alternative text
    :name: own-question-image
    :type: file

    One picture per question. The picture is the same in all languages; the alternative text is translated.

Incomplete questions
--------------------

A question without text, with fewer than 2 or more than 6 answers, or
without a right answer is saved, but marked :guilabel:`Incomplete (not
in rounds)`. It is left out of rounds, learning page and counts. TYPO3
shows a message when you save.

Pages with content elements of a set are removed from the page cache
when you change its questions. After changes directly in the database
flush the caches yourself.

..  _own-sets-translate:

Translate a set
===============

Own sets use the normal translation of TYPO3 records.

#.  Translate the **folder** into the language first (for example with
    the :guilabel:`Page` module). TYPO3 offers to translate a record only
    in languages its folder has.
#.  Open the set and choose the language in the menu at the top of the
    form (or use :guilabel:`Localize` in the :guilabel:`Records` module).
    Courses, questions and answers are translated together with the set.
#.  Translate the texts. Which answers are right and the picture are
    taken from the original.

The module lists for every set which languages are translated, partly
translated or missing.

..  figure:: /Images/BackendModuleOwnSets.png
    :alt: Area Own sets: buttons for a new set per folder, list with the set House rules, 2 courses, 4 questions, Deutsch translated, Français partly, export links, and the import form
    :class: with-shadow

    The area :guilabel:`Own sets` with list, translation state, export and import.

 A round uses the language of the page; if a text
is not translated, the original is shown.

..  _own-sets-import:

Import
======

:guilabel:`Content > Qwissit > Own sets > Import questions` reads a CSV file
from a spreadsheet or the JSON of an export, at most 2 MB and 5,000
questions.

#.  Choose the file and click :guilabel:`Show preview`. The preview lists
    the courses with counts per level and every faulty row with the
    reason.
#.  Choose where the questions go: into a **new set** (name and folder),
    **added to a set** (courses with the same name get the questions,
    others are created) or **replace a set** (all its questions so far
    are deleted; courses with the same name keep their content
    elements).
#.  Confirm. Faulty rows are left out.

The preview is kept for one hour.

CSV
---

The first row names the columns. Comma or semicolon, UTF-8 with or
without BOM. :guilabel:`Download the template (CSV)` gives a file with
two examples.

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   - Column
        - Content
    *   - `course`
        - Name of the course. Required.
    *   - `level`
        - `easy`, `medium`, `hard` (or `1`, `2`, `3`, or the German,
          Spanish or French word). Required.
    *   - `question`
        - The question. Required.
    *   - `answer1` … `answer6`
        - The answers; `answer1` and `answer2` are required.
    *   - `correct`
        - Numbers of the right answers, for example `2` or `1,3`.
          Required.
    *   - `explanation`
        - Shown after the answer. Optional.
    *   - `image_url`
        - Optional. The import gives a hint; choose the picture in the
          form after the import.

Column names may also be German, Spanish or French (`Kurs`, `Frage`,
`Antwort1`, `richtig` …). A CSV file holds one language: it is imported
into the default language of the site.

JSON
----

The JSON format `qwissit-local-set` is written by the export of this
extension and by the export of the Qwissit plugin for WordPress. It
contains the translations as language codes (`de`, `fr`, …). They are
imported into the site languages with the same code; languages the site
does not have are skipped with a hint.

The file also names its own language. TYPO3 keeps originals in the
default language of the site, so a file in another language is turned
around when it has a translation into the default language: those texts
become the originals, the language of the file becomes a translation
(for example a German WordPress set with an English translation on a
site in English). Without such a translation the preview warns: the
texts would be saved as originals in the default language.

..  _own-sets-export:

Export
======

In the list of own sets, column :guilabel:`Export`:

*   :guilabel:`JSON` – the whole set with all translations, for a backup
    or another TYPO3 or WordPress website.
*   :guilabel:`CSV` – the original language; one more CSV link per
    translated language. For a spreadsheet.
