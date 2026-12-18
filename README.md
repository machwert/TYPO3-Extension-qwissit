# Qwissit for TYPO3 – learning quizzes

The extension `qwissit` adds learning quizzes to TYPO3. A quiz is a content element on a page: visitors read a
learning page, practise in rounds by level (easy, medium, hard) and take an exam. Their progress is shown as a
mosaic – every right answer turns a tile.

There are two kinds of sets, both with the same content element and the same player:

- **Qwissit sets** – question sets made by Qwissit, for example for certifications, boat licences, first aid or
  citizenship tests. Your site connects with Qwissit once. Free sets run at once; other sets run as a trial until
  your site has a licence.
- **Own sets** – sets you create yourself as records in TYPO3 (set, courses, questions, answers) or import as CSV or
  JSON. They run on your website only, without Qwissit, without a licence and without limits.

Results are stored for logged-in frontend users and for guests, and shown in the backend module with charts and a
CSV export.

## Versions

| Line | TYPO3         | PHP   | Branch |
|------|---------------|-------|--------|
| 2.x  | 12.4, 13.4, 14 | ≥ 8.1 | `main` |
| 1.x  | 11.5          | ≥ 8.1 | `v11`  |

Both lines have the same features (2.5.1 = 1.5.1).

## Installation

With Composer – it picks the line that fits your TYPO3 version:

```bash
composer require makewert/qwissit
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

Without Composer: install `qwissit` from the
[TYPO3 Extension Repository](https://extensions.typo3.org/extension/qwissit) in the Extension Manager, or download the
ZIP file from [www.qwissit.com/en/typo3-extension/](https://www.qwissit.com/en/typo3-extension/).

After the installation open the module **Qwissit** as an administrator. For Qwissit sets, connect the site there; for
own sets no connection is needed.

## Documentation

- Illustrated guide with every step: [English](https://www.qwissit.com/en/typo3-extension/),
  [Deutsch](https://www.qwissit.com/de/typo3-extension/), [Español](https://www.qwissit.com/es/typo3-extension/),
  [Français](https://www.qwissit.com/fr/typo3-extension/)
- Reference in the folder [`Documentation/`](Documentation/) (installation, configuration, editors, own sets,
  developers, privacy, known problems)
- Changes of every version: [`CHANGELOG.md`](CHANGELOG.md)

## Support

Questions and error reports: info@makewert.com

## Licence

GPL-2.0-or-later, see [`LICENSE.txt`](LICENSE.txt). Copyright © 2026 Volker Golbig, makewert.
