..  _editor:

===========
For editors
===========

..  _content-element-quiz:

Content element "Qwissit quiz"
==============================

Create a new content element and choose :guilabel:`Qwissit quiz` in the
tab :guilabel:`Plugins` of the wizard.

..  figure:: /Images/BackendWizard.png
    :alt: Wizard New Page Content, tab Plugins, with the elements Qwissit quiz and Qwissit: my progress
    :class: with-shadow

    The two content elements of the extension in the wizard.

The settings are in the tab :guilabel:`Qwissit` of the form, in four
tabs of their own (Set and course, Tabs and rounds, Display, Who plays). After choosing a set the form reloads and offers its
courses.

..  _quiz-set-and-course:

Tab "Set and course"
--------------------

..  figure:: /Images/BackendElementSet.png
    :alt: Form of the content element, tab Qwissit, sub-tab Set and course: set TCCD 14 LTS – trial, one course, course Extbase
    :class: with-shadow

    A course of a paid Qwissit set without a licence: marked as "trial".

..  confval:: Set
    :name: quiz-set
    :type: select

    A Qwissit set or one of your :ref:`own sets <own-sets>`. Qwissit sets
    are listed once the site is connected; paid sets without a licence
    are marked "trial" or "licence needed".

..  confval:: Content
    :name: quiz-scope
    :type: select
    :default: One course

    One course
        Learning page, practice and exam of one course.
    Whole set (list of all courses)
        All courses of the set as a list; the visitor opens one of them.
    Exam of the whole set
        Only the exam, with questions from all courses.

..  confval:: Course
    :name: quiz-course
    :type: select

    Only with :guilabel:`One course`.

..  confval:: Exam of the whole set below the courses
    :name: quiz-set-exam
    :type: boolean
    :default: on

    Only with :guilabel:`Whole set`.

..  _quiz-tabs:

Tab "Tabs and rounds"
---------------------

..  figure:: /Images/BackendElementTabs.png
    :alt: Form of the content element, sub-tab Tabs and rounds: check boxes Learning page, Practise, Exam, order of the tabs, tab shown first
    :class: with-shadow

    Tabs and rounds.

..  confval:: Learning page / Practise / Exam
    :name: quiz-tabs
    :type: boolean
    :default: Practise and Exam on, Learning page off

    Which tabs the element shows. The learning page needs a set or
    course that has one.

..  confval:: Order of the tabs
    :name: quiz-tab-order
    :type: select
    :default: Learning page, Practise, Exam

..  confval:: Tab shown first
    :name: quiz-first-tab
    :type: select
    :default: The first of the order

..  confval:: Questions per practice round
    :name: quiz-questions
    :type: select
    :default: 20

    6, 12 or 20.

..  confval:: Questions in the exam
    :name: quiz-exam-questions
    :type: select
    :default: 30

    12, 20 or 30, at most as many as the set has.

..  confval:: Time limit of the exam in minutes
    :name: quiz-time-limit
    :type: int
    :default: 0

    0 = no time limit.

..  confval:: Passed from percent
    :name: quiz-pass
    :type: int
    :default: 80

    0 = no pass mark: the player then shows no "passed" or "not passed".

..  confval:: After the exam
    :name: quiz-exam-review
    :type: select
    :default: Show all questions with their answers

    What learners see at the end of an exam besides the grade, which
    is always shown: all questions with their answers and explanations,
    only the questions answered right, or no questions. Questions that
    are not shown are not sent to the browser. An exam that does not
    show everything says so on its start screen.

..  _quiz-access:

Tab "Who plays"
---------------

..  confval:: Guests may play without login
    :name: quiz-guests
    :type: boolean
    :default: off

    Off: only logged-in frontend users can start a round. Others see a
    link to the login page.

    On: guests play as well. Their progress is kept by a cookie with a
    random value (`qwissit_guest`, one year).

..  confval:: Login page for guests
    :name: quiz-login-page
    :type: page

    Page with the login form for this element. Empty: the login page of
    the :ref:`display settings <display>`.

..  _quiz-display:

Tab "Display"
-------------

..  confval:: Display on the page
    :name: quiz-display-mode
    :type: select
    :default: As in the settings of the site

    :guilabel:`Standard`: tabs, levels and mosaic. :guilabel:`Buttons`:
    one button per level and for the exam, the round opens in a window
    over the page. Buttons need the tab Practise or Exam.

..  confval:: Open in a window of its own
    :name: quiz-window
    :type: select
    :default: As in the settings of the site (off by default)

    Yes: the round plays in a window over the page, to the end. No: the
    round plays in the content element. Hidden with
    :guilabel:`Buttons`, which always use the window.

..  _quiz-frontend:

On the website
--------------

..  figure:: /Images/FrontendLearningPage.png
    :alt: Content element on the website with the tabs Learning page and Practise; the learning page with a player for reading aloud and a table of contents
    :class: with-shadow

    Tab "Learning page". In a trial only its beginning is shown.

..  figure:: /Images/FrontendPractise.png
    :alt: Tab Practise: small mosaic with the stamp Passed, result 92 percent, buttons New round and See the animation again
    :class: with-shadow

    Tab "Practise" of a logged-in visitor after some rounds.

..  figure:: /Images/FrontendExplanation.png
    :alt: A wrong answer is marked red, the right one green, with the explanation below and the button Next
    :class: with-shadow

    After each answer the player shows the right answer and the explanation. Questions answered wrong come back at the end of the round.

..  figure:: /Images/FrontendResult.png
    :alt: End of the round: picture of the course, grade 100 percent, 12 of 12 right at the first try, result saved
    :class: with-shadow

    At the end of a round the mosaic turns into the picture of the course. The result is saved on the website.

In the page module the element shows its set, course and tabs:

..  figure:: /Images/BackendPageModule.png
    :alt: Page module Layout with the content elements Qwissit quiz (TCCD 14 LTS, Extbase, Learning page · Practise · Exam, guests may play), Login Form and Qwissit: my progress
    :class: with-shadow

    Preview in the page module.

..  _preview-editors:

Trying it out as an editor
--------------------------

An editor who is logged in to the backend and may edit the page can
play on the website without a frontend login. The player then shows
"Preview – the result is not saved." Nothing is stored and nothing
counts.

..  _content-element-progress:

Content element "Qwissit: my progress"
======================================

Shows logged-in visitors their own results of all Qwissit content
elements of the site, with links to the pages. It has no settings. Put
it for example on a page "My account" that only logged-in users can
see.

..  figure:: /Images/FrontendMyProgress.png
    :alt: My progress: the course Extbase with a mosaic for Trial (passed, 100 percent) and grey mosaics for Easy, Medium, Hard and Exam marked With a licence
    :class: with-shadow

    "My progress" of a visitor who played the trial. Levels that need a licence are grey.


..  _results:

Results
=======

:guilabel:`Content > Qwissit > Results` shows how much is played, with
charts. :guilabel:`Content` starts with :guilabel:`All content elements`;
next to it you choose the period: :guilabel:`Day` (the last 30 days),
:guilabel:`Week` (12 weeks, Monday to Sunday), :guilabel:`Month`
(12 months) or :guilabel:`Year` (all years). The choice stands in the
address of the page.

*   Three numbers: people and rounds of the running section (today, this
    week, this month, this year) with the change against just as many
    days of the section before, and rounds per person.
*   :guilabel:`People and rounds over time` as lines and
    :guilabel:`Levels over time` as stacked columns (Easy, Medium, Hard,
    Exam; Extra and Trial when there are such rounds). The last point and
    the hatched column are still running. The mouse, a tap or the arrow
    keys show the values of a section.
*   :guilabel:`Most played content`: the ten elements with the most rounds
    in the period (only for all content elements).
*   :guilabel:`Shares in the period` as rings: levels, logged in or
    guests, and passed. "Passed" counts rounds of elements with a pass
    mark; without such rounds the ring is left out.

A round counts when it is finished, on the day it ended in the time zone
of TYPO3. People are different learners (logged in or as a guest) with
at least one finished round in the section; someone who plays on two
days counts on both days, but once in the week.
:guilabel:`How it is counted` at the end of the page says the same.

Choose one element under :guilabel:`Content` to see, below the charts,
one row per person with the best result per level. With a pass mark,
passed results are green. :guilabel:`Download CSV` exports the list.

Which sets stand on which pages, in which languages, and how to put
another set on a new page: :ref:`sets`.

..  figure:: /Images/BackendModuleResults.png
    :alt: Area Results for all content elements, period Week: three numbers, the line chart People and rounds over time, stacked columns Levels over time, the list Most played content and three rings Shares in the period
    :class: with-shadow

    The area :guilabel:`Results` for all content elements, period :guilabel:`Week`.

..  figure:: /Images/BackendModuleResultsPeople.png
    :alt: Table People of one content element: person, best result for Easy, Medium, Hard and Exam, rounds and last date, with the button Download CSV
    :class: with-shadow

    One content element chosen: one row per person below the charts.


Frontend users are shown with their name and user name, guests as
"Guest" with a short code.
Editors see the elements on pages they may access.

Results whose browser tab was closed too early are fetched by the
hourly command (see :ref:`scheduler`). If the command does not run, the
module fetches them when it is opened, at most once an hour.

..  _translations-elements:

Translated pages
================

Translate a Qwissit content element like any other content element. The
round, the learning page and the player use the language of the page.
Results of all languages are counted at the element of the default
language.

For Qwissit sets the languages German, English, Spanish, French, Hindi
and Chinese are available, depending on the set. Own sets use your
translated records (see :ref:`own-sets-translate`).
