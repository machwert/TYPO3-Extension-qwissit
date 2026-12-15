..  _developer:

==============
For developers
==============

..  _result-saved-event:

Event: a result was saved
=========================

..  php:namespace:: Makewert\Qwissit\Event

..  php:class:: ResultSavedEvent

    Dispatched (PSR-14) after a result of a round was stored on this
    site, for Qwissit sets and own sets, also when the result comes in
    later by the hourly command. Use it to give points, send a
    certificate or mark a course as done.

    ..  php:method:: getRow()

        :returntype: array

        The stored row, see the keys below.

    ..  php:method:: getFrontendUserId()

        :returntype: int

        Uid of the frontend user, `0` for guests. Previews of editors
        are not saved and dispatch no event.

    ..  php:method:: getGrade()

        :returntype: int

        Result in percent.

    ..  php:method:: isPassed()

        :returntype: bool

    ..  php:method:: getMode()

        :returntype: string

        `easy`, `medium`, `hard`, `extra`, `exam` or `trial`.

    ..  php:method:: getContentUid()

        :returntype: int

        Uid of the content element (default language).

    ..  php:method:: getSiteIdentifier()

        :returntype: string

Keys of :php:`getRow()`:

..  list-table::
    :header-rows: 1
    :widths: 25 75

    *   - Key
        - Meaning
    *   - `source`
        - `0` Qwissit set, `1` own set
    *   - `attempt_id`
        - Number of the round
    *   - `activity`
        - Key of the element and course the result belongs to
    *   - `content_uid`, `page`
        - Content element and page
    *   - `learner`
        - Pseudonym of the person
    *   - `fe_user`
        - Uid of the frontend user, `0` for guests
    *   - `set_id`, `course_id`
        - Set and course (`0` = whole set)
    *   - `mode`
        - Level or `exam`
    *   - `grade`, `correct`, `total`
        - Percent, right answers, questions
    *   - `finished_at`
        - Unix time
    *   - `pass`, `passed`
        - Pass mark of the element in percent (`0` = none), passed yes/no
    *   - `site`
        - Identifier of the site

Example listener (TYPO3 13 and 14):

..  code-block:: php
    :caption: EXT:my_site/Classes/EventListener/QuizPassed.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MySite\EventListener;

    use Makewert\Qwissit\Event\ResultSavedEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    #[AsEventListener(identifier: 'my-site/qwissit-passed')]
    final class QuizPassed
    {
        public function __invoke(ResultSavedEvent $event): void
        {
            if ($event->getFrontendUserId() === 0 || !$event->isPassed()) {
                return;
            }
            // e.g. add the user to a group, send a certificate …
        }
    }

In TYPO3 11 and 12 register the listener in `Configuration/Services.yaml`:

..  code-block:: yaml
    :caption: EXT:my_site/Configuration/Services.yaml

    services:
      MyVendor\MySite\EventListener\QuizPassed:
        tags:
          - name: event.listener
            identifier: 'my-site/qwissit-passed'

..  _console-commands:

Console command
===============

..  code-block:: bash

    vendor/bin/typo3 qwissit:sync-results

Fetches results the browser could not save, scores exams of own sets
whose time ran out, sends waiting deletions and cleans up. Run it
hourly, see :ref:`scheduler`.

..  _routes:

Requests under /_qwissit/
=========================

A PSR-15 middleware in the frontend stack answers these paths below the
base of every site language (for example `/de/_qwissit/api/…`):

`/_qwissit/api/*`
    JSON for the content elements (start screen, start of a round,
    learning page, saving a result, course, "My progress"). Answers carry
    `Cache-Control: no-store`.

`/_qwissit/p/*`
    The player and its files (scripts, fonts, pictures, sounds). For
    Qwissit sets they are fetched by the web server from Qwissit and
    passed on; for own sets they come from
    `EXT:qwissit/Resources/Public/Player/`.

The browser of the visitor never connects to qwissit.com.

..  _tables:

Database tables
===============

..  list-table::
    :header-rows: 1
    :widths: 35 65

    *   - Table
        - Content
    *   - `tx_qwissit_installation`
        - Connection of a site with Qwissit (key, licences, settings)
    *   - `tx_qwissit_result`
        - Results of all rounds
    *   - `tx_qwissit_learner`
        - Which frontend user a pseudonym belongs to
    *   - `tx_qwissit_set`, `tx_qwissit_course`, `tx_qwissit_question`,
          `tx_qwissit_answer`
        - Own sets (records with translations)
    *   - `tx_qwissit_round`, `tx_qwissit_progress`
        - Rounds and progress of own sets
    *   - `tt_content.tx_qwissit_course`
        - Content element belongs to the learning page of a course

..  _deleting-users:

Deleting frontend users
=======================

When a frontend user is deleted with the DataHandler (list module,
scheduler tasks that use the DataHandler), the extension deletes the
user's results, rounds and progress on this site and asks Qwissit to
delete the data there. If Qwissit cannot be reached, the deletion waits
and is sent again by the hourly command.

Users deleted directly in the database are not noticed. Use
:guilabel:`Content > Qwissit > Data of a person` for them while the
frontend user still exists, or delete them with the DataHandler.
