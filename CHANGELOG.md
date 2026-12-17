# Changelog

Two lines with the same features: 2.x for TYPO3 12.4–14, 1.x for TYPO3 11.5 (2.1.0 = 1.1.0).

## 2.4.0 / 1.4.0 – 17 December 2026

- Backend module: the area "Own sets" becomes "Sets" with the tabs "In use" and "Add". "In use" lists the sets in
  content elements (also on hidden pages): own sets with copy, export and delete (with a dialog that names courses,
  questions and the pages that then show "Set not found"), sets of Qwissit with their pages and the licence state
  ("Get a licence"/"Renew" for admins). Language pills per set and page: translated, partly, missing ("+ FR"
  translates an own set with all courses, questions and answers, or a page with its Qwissit elements; the page stays
  hidden). "Add" lists own sets not used yet and the other sets of Qwissit of the site, with a search, "Show more"
  and "Put on a new page" (a hidden page with one Qwissit element, opened in the page module). Several sites: a
  choice of the site. Import is a view of its own ("Sets › Import").
- Editors may try a Qwissit element on a hidden page they may edit (the round is a preview).
- Content elements through the content rendering of the site (`lib.contentElement`): frame, spacing and header can be
  chosen, the header shows in the frontend.
- Set field of the element: categories and sets A–Z, a search field, a hint "Get a licence" for a trial (admins);
  choosing another set empties the course.
- Learning page off by default (element and own set); "Order of the tabs" before "Tab shown first"; module icon in
  the style of the logo.

## 2.3.0 / 1.3.0 – 17 December 2026

- Languages under domains of their own: connecting reports the domains of all languages of the site, and a round
  starts with the address of its page. The player now runs on `example.de` as well as on `example.com`; one licence
  holds for all of them. Versions before could play only under the base of the site.
- Settings: says what a licence applies to (all pages of this site, with its domains). If the addresses of the site
  changed (new language domain, domain move), a box shows reported and current addresses and reports them again after
  a confirmation – never by itself, so a staging copy with a copy of the database leaves the website alone.
- Renamed site identifier: the site finds its connection again by its address and keeps licences and pseudonyms. With
  several former connections of this address the module lets the admin choose one.

- Import of own sets: a JSON in another language than the default language of the site (e.g. a German WordPress set
  on an English site) gave its texts to the default language and dropped the translation into it. Now the texts in
  the default language become the originals and the language of the file a translation. Without such a translation
  the preview warns; for a CSV it names the language the texts go into.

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
