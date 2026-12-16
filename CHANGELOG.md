# Changelog

Two lines with the same features: 2.x for TYPO3 12.4–14, 1.x for TYPO3 11.5 (2.1.0 = 1.1.0).

## 2.2.1 / 1.2.1 – 16 December 2026

- Colours: the main colour (circles of the courses, chosen level) is empty by default the colour of the set of the
  element, no longer a darker tone of the accent colour.

## 2.2.0 / 1.2.0 – 16 December 2026

Same look on TYPO3, WordPress and Moodle, and the corrections of the WordPress plugin review.

- Security: the proxy passes only the known fields of a round's call on (session, question, answers, pause,
  report), each sanitized; anything else in the request is dropped. Also for rounds of own sets.
- Colours: main colour empty by default (= the accent colour 50 % darker; the old default #2a3352 counts as empty),
  new setting "tileColor" (empty = the colour of each set). The chosen level shows the tile colour of the set, the
  full-screen button is light with a grey border, calm hover for levels and "Watch the animation again"; the × and
  the language chips keep their colours on sites whose theme colours every button.
- On a phone the element reaches from edge to edge; mosaic preview 320 px, aligned at the top; the same space
  between levels and preview or running mosaic.
- Player: the current tile in the accent colour, side by side from 680 px of its own width, less space at the top.
  The embedded learning page lines up with the tabs.
- Module: the tab "Connection and licences" is now "Settings". Links from the frontend and the way back from PayPal
  open the module without a route token (no more login page without target).

## 2.1.0 / 1.1.0 – 15 December 2026

Own sets: quizzes that run on this website without Qwissit.

- Records set → course → question → answer in any folder of the page tree, with the normal rights and the
  translation of TYPO3 (translate the folder first, then the set: courses, questions and answers come along).
- A question without text, with fewer than 2 or more than 6 answers or without a right one is marked incomplete and
  left out of rounds, learning page and counts; the editor gets a message when saving.
- Content element "Qwissit quiz": choice between Qwissit sets and own sets. A deleted or hidden own set shows editors
  "set not found" and visitors nothing; such a page is not kept in the page cache.
- Rounds, results, "My progress" and the learning page of own sets in TYPO3 itself (tables `tx_qwissit_round`,
  `tx_qwissit_progress`), also on a site that was never connected to Qwissit. `ResultSavedEvent` with source "own
  set". Deleting a frontend user removes its rounds and progress.
- Backend module, area "Own sets": list with courses, questions and state of the translations; import of CSV
  (preview with counts per course and level, faulty rows, add or replace) and of JSON (format
  `qwissit-local-set`, also the export of the WordPress plugin, with translations); export as JSON or as CSV per
  language; template.
- The language of a round follows the language of the page, also when it changes during the round.
- Disconnect keeps the data of the learners at Qwissit for 30 days (main button of the dialog): connecting again
  within that time carries on with rounds and progress. "Disconnect and delete now" deletes at once, as before.
  Deletions of persons wait while the site is disconnected and are sent after connecting again.

## 2.0.0 / 1.0.0 – betas 1–4 (December 2026)

Qwissit sets on a TYPO3 website.

- Connect a site in the backend module Qwissit; licences by purchase, licence key or link; extend, disconnect and
  move licences to a new installation.
- Content elements "Qwissit quiz" (set or course, tabs learning page, practise, exam, guests yes/no, pass mark) and
  "My progress"; the player runs through the site (`/_qwissit/`), the browser talks to the site only.
- Results in TYPO3 (`tx_qwissit_result`), `ResultSavedEvent`, catch-up with the command `qwissit:sync-results`,
  data of a person (export, delete), deleting a frontend user deletes its data at Qwissit.
- Page cache aware: personal parts come by script; a new licence state empties the pages with elements.
