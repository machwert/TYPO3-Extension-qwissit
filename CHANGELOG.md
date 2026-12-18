# Changelog

Two lines with the same features: 2.x for TYPO3 12.4–14, 1.x for TYPO3 11.5 (2.1.0 = 1.1.0).

## 2.5.2 / 1.5.2 – 18 December 2026

- Start screen of an exam with "After the exam" set to "only the questions answered right" or "no questions": the
  text no longer says first that everything is shown at the end and then the opposite. One sentence names what the
  learner will see.
- Exams of own sets tell nothing before their end: the answers of the player no longer carry which questions were
  answered right (field "known"), and the answers of an exam count for the progress when it is over, not while it
  runs. Exams of Qwissit sets already work like this (server).
- Audio of the learning pages: a visitor makes the site fetch at most 40 files per hour from Qwissit (kept files are
  always sent), the folder var/qwissit-audio keeps at most 300 MB (the files fetched longest ago go) and a file is
  at most 32 MB. `$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour']` (0 = no limit) and
  `['audioMaxBytes']` change the limits.
- Title of the extension: "Qwissit – learning quiz", so that a search for "quiz" in the TER finds it.

## 2.5.1 / 1.5.1 – 18 December 2026

- The three colours (accent, main, tiles) moved from the extension configuration to the module: Qwissit › Settings ›
  Display › Colours, per site, each with a colour picker and a hex field (empty = standard). One place for everything
  about the display. A site that has not saved its colours in the module keeps the values of the extension
  configuration: the module shows them and "Save" takes them over. The extension configuration offers no settings any
  more.
- New field "After the exam" in the tab "Tabs and rounds" of the element: show all questions with their answers (as
  before, the default), only the questions answered right, or no questions. The grade is always shown. Questions that
  are not shown never reach the browser. An exam that does not show everything says so on its start screen.
- Field "Set" of the element: own sets that share their name show their uid behind it ("House rules [46]"), so
  that they can be told apart.
- Result of an exam: the ring around the number of the shown question is no longer cut off at the left edge.
- Module › Data of a person is a list now: all frontend users with results (on all sites of this TYPO3, newest result
  first) with a search field that filters in the browser by user name, name or e-mail address. A click on a person
  shows the results (page, level, result, date) with "Export as JSON" and "Delete the data of this person". Someone
  without a finished round is opened with the uid of the frontend user.
- Deleting the data of a person asks first, in a dialog with the focus on Cancel; it did so at once before.
- A user name or an e-mail address no longer appears in an address of the module (the search was a link with the
  entered text); only the uid of the frontend user does.
- The texts say what happens: results are shown and deleted on all sites of this TYPO3, not only "this website".
- "Text for your privacy policy" moved from "Data of a person" to the end of Settings.

## 2.5.0 / 1.5.0 – 18 December 2026

- Documentation: link to the illustrated guide on qwissit.com (German, English, Spanish, French) on the start page;
  Settings › Display with the full-screen button and the hex field; new pictures of the area "Results".
- New setting "Open in a window of its own" (module Qwissit › Settings › Display, off by default; each content
  element can choose otherwise in its new tab "Display"): a round opens in a window over the page and is played there
  to the end, with its result and "New round". Closing the window (× or Escape) leads back to the same place on the
  page, which shows the new standing. A round that is still running is offered with "Continue the round".
- New setting "Display on the page": Standard (tabs, levels and mosaic, as before) or Buttons – one button per level
  (Easy, Medium, Hard) and for the exam, each opens its round in the window. In a set element the list of courses
  stays as it was, each row with its buttons (on a phone right-aligned next to "0 of 3").
- TYPO3 11–13: the module icon is no longer the coloured logo (TYPO3 11) or four tiles all in black or white
  (TYPO3 12, 13) but the tiles of TYPO3 14: two in the text colour of the menu, two in the blue of TYPO3 14 (light blue
  on the dark menu of TYPO3 11 and 12, a darker blue on the light menu of TYPO3 13).
- TYPO3 11–13: the backend module shows the heading "Qwissit" with these tiles before it again, at the top right on the
  line of the tabs (these versions have no bar above that names the module, so hiding the heading had left the module
  without a title there). The empty grey doc header above it is gone. TYPO3 14 stays as it was.
- Security, access: an element on a page below a page with "Extend to subpages" (hidden, start or stop time, access
  for groups) could be reached through the routes of the extension by someone who may not see that branch, with the
  uids of page and element. The routes now check every page above, as TYPO3 does for the page itself.
- Security, frontend users: the results of a frontend user are deleted only after TYPO3 really deleted the user. Until
  now a delete that TYPO3 then refused (backend user without the right on the record or its folder) had already
  removed the results here and at Qwissit.
- Security, guests: the cookie `qwissit_guest` carries a signature of the site. A value a script makes up no longer
  counts as a known guest, so the limit of new guests per hour cannot be skipped. Cookies of older versions keep
  their guest and progress and get the signature with the next call.
- Security, proxy: files and the calls of a round always get their content type from this site (by the ending of the
  file) and the policy `default-src 'none'; sandbox`, whatever the server answers. Nothing passed through the proxy
  can run as a page of this site.
- Security, workspaces: an element made or changed in a workspace cannot be played before it is published.
- Security, several sites: the routes of a site answer only for elements on pages of that site. An element of
  another site of the same TYPO3 is no longer played with the connection and licences of this one.
- Security, import of own sets: no import in a workspace (own sets have no versions, the import would be live at
  once). Translations are written only in languages the backend user may edit, the default language included; with
  "Replace", content elements of the learning page of removed courses stay when the user may not edit content elements.
- Privacy, results in the module: name and user name of a frontend user are shown only to backend users who may read
  the table of frontend users and their folder. Others see "Logged-in user" with the first characters of the
  pseudonym, in the list and in the CSV file.
- Security, backend module: steps that change something (delete the data of a person, connect, disconnect, save the
  display settings, redeem a licence key, send a suggestion, import, and the steps of the area "Sets") run only as
  the form of the module with its token. Until now a plain link to the backend with such a step in its address was
  carried out for an admin who was logged in (TYPO3 passes links into the module); now the module answers "Nothing
  was changed. Please use the button on this page."
- Security, page cache: a visitor whose page came from the page cache with levels the set no longer offers took
  every page with a Qwissit element out of the page cache, as often as they asked. Now only the page of the element
  goes, at most once a minute per page; after a start Qwissit refused for want of a licence all element pages go,
  at most once a minute.
- Mosaic of the start screen: with 7, 14, 21 or 28 questions in a round only a few tiles were shown as answered,
  whatever the progress; every tile fills now.
- Input checks (colours, set and course values of an element, levels, paths of the proxy and of the files of the
  player) no longer accept a value with a line break at its end.
- Two texts of Settings › Display (full-screen button, hex value) were English in German, Spanish and French.
- Backend module, area "Results": charts above the table. The choice "Content" starts with "All content elements",
  next to it the period Day / Week / Month / Year (last 30 days, 12 weeks, 12 months, all years; for all years the lines have a point per month). Three numbers
  (people and rounds of the running section with the change against just as many days before, rounds per person), a
  line chart "People and rounds over time", stacked columns "Levels over time", "Most played content" (for all
  elements) and three rings "Shares in the period": levels, logged in or guests, passed (only with a pass mark).
  Every chart shows its values under the mouse, on a tap and with the arrow keys; light and dark scheme, no library
  and no call to another server. Counted are finished rounds on the day they ended in the time zone of TYPO3, of
  the elements on pages the backend user may read. The table of the people with the CSV download follows below when
  one element is chosen; "How it is counted" explains the numbers.
- Backend module: no visible heading "Qwissit" above the tabs any more (the bar above names the module); it stays for
  screen readers. The bar above shows icon and name of the module a little larger (also in the dark scheme), and the
  tabs follow close below it.
- Icon of the module (TYPO3 12–14): smaller 2×2 tiles without the filled square behind them, two of them in the
  accent colour of the TYPO3 icons (bluish in TYPO3 14), like the other icons of the module menu.
- Backend module, Settings › Display: "Show the full-screen button on the Qwissit content elements" (on by default).
  Switched off, quiz and set elements show no full-screen button.
- Settings › Display › Colour of your own: a field for the hex value next to the colour picker (#aabbcc, aabbcc or
  #abc); both show the same colour, and typing or picking a colour chooses "Colour of your own".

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
