<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Area "Own sets" of the backend module: the sets the backend user may see with courses, questions, incomplete
 * questions and the state of their translations per language of the site; links into the form and the list module;
 * import (CSV or JSON, preview first) and export (JSON, CSV per language, template). Records are kept with the forms
 * of TYPO3 (FormEngine, list module, translation): the module only lists, imports and exports.
 */
final class OwnSets
{
    /** Seconds a preview of an import is kept. */
    public const KEEP = 3600;

    private ServerRequestInterface $request;
    /** @var callable(array):string URL of the module */
    private $url;
    /** @var callable(string,string,string):string form of the module */
    private $form;

    public function __construct(ServerRequestInterface $request, callable $url, callable $form)
    {
        $this->request = $request;
        $this->url = $url;
        $this->form = $form;
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function url(array $params): string
    {
        return ($this->url)($params);
    }

    private function form(string $action, string $inner, string $class = 'qw-inline'): string
    {
        return ($this->form)($action, $inner, $class);
    }

    // ----- Links into TYPO3 -------------------------------------------------------------------------------------------

    private function editUrl(string $table, int $uid, string $what = 'edit'): string
    {
        try {
            return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('record_edit', [
                'edit' => [$table => [$uid => $what]],
                'returnUrl' => $this->url(['action' => 'sets']),
            ]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** The list module of a folder (v14 calls it "records"). */
    private function listUrl(int $pid): string
    {
        foreach (Typo3Version::atLeast(14) ? ['records', 'web_list'] : ['web_list'] as $route) {
            try {
                return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute($route, ['id' => $pid]);
            } catch (\Throwable $e) {
                continue;
            }
        }
        return '';
    }

    /** Scheme and host of this backend, for absolute addresses of pictures in an export. */
    private function host(): string
    {
        $params = $this->request->getAttribute('normalizedParams');
        return $params instanceof NormalizedParams ? rtrim($params->getRequestHost(), '/') : '';
    }

    // ----- Data -------------------------------------------------------------------------------------------------------

    /** Folders (and pages) with own sets or folders a new set may go into: pid => title (path). */
    private function folders(): array
    {
        $rows = Db::rows('pages', 'SELECT uid, title FROM pages WHERE deleted = 0 AND doktype = 254 AND sys_language_uid = 0 ORDER BY title, uid');
        $out = [];
        foreach ($rows as $row) {
            if (Import::mayWrite((int)$row['uid'])) {
                $out[(int)$row['uid']] = (string)$row['title'] . ' [' . (int)$row['uid'] . ']';
            }
        }
        return $out;
    }

    /** Incomplete questions of a set (originals, not hidden). */
    private function incomplete(int $setId): int
    {
        $courses = array_map('intval', array_column(Sets::courseRows($setId), 'uid'));
        if ($courses === []) {
            return 0;
        }
        return (int)Db::one(Sets::QUESTION, 'SELECT COUNT(*) FROM ' . Sets::QUESTION . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1) AND incomplete = 1 AND parentid IN (' . Db::marks($courses) . ')', $courses);
    }

    /**
     * State of the translation of a set per language of its site: complete (every text of the set, its courses,
     * questions and answers has a translation record), partial or missing.
     *
     * @return array<int,array{title:string,state:string,done:int,total:int}>
     */
    public static function translationStates(array $set): array
    {
        $courses = array_column($set['courses'], 'id');
        $questions = [];
        foreach ($courses as $courseId) {
            foreach (Sets::questions((int)$courseId) as $q) {
                $questions[] = $q['id'];
            }
        }
        $answers = $questions === [] ? [] : array_map('intval', array_column(Db::rows(Sets::ANSWER, 'SELECT uid FROM ' . Sets::ANSWER . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1) AND parentid IN (' . Db::marks($questions) . ')', $questions), 'uid'));
        $total = 1 + count($courses) + count($questions) + count($answers);
        $out = [];
        foreach (Import::languages($set['pid']) as $languageId => $language) {
            $done = count(Sets::overlays(Sets::SET, [$set['id']], $languageId))
                + count(Sets::overlays(Sets::COURSE, $courses, $languageId))
                + count(Sets::overlays(Sets::QUESTION, $questions, $languageId))
                + count(Sets::overlays(Sets::ANSWER, $answers, $languageId));
            $state = $done === 0 ? 'missing' : ($done >= $total ? 'complete' : 'partial');
            $out[$languageId] = ['title' => $language['title'], 'state' => $state, 'done' => $done, 'total' => $total];
        }
        return $out;
    }

    // ----- Pages ------------------------------------------------------------------------------------------------------

    public function page(): string
    {
        $sets = Sets::all();
        $folders = $this->folders();
        $html = '<div class="qw-card"><h2>' . $this->e(T::__('Own sets')) . '</h2><p>'
            . $this->e(T::__('Own sets are records in a folder of the page tree: set, courses, questions with 2 to 6 answers. They run on this website without Qwissit, without a licence and without limits. Translate them like other records into the languages of the site.')) . '</p>';
        if ($folders) {
            // links, no script: the backend of TYPO3 13/14 allows no inline handlers
            $html .= '<div class="qw-row"><span>' . $this->e(T::__('New set in the folder')) . '</span>';
            foreach ($folders as $pid => $title) {
                $html .= '<a class="btn btn-default" href="' . $this->e($this->editUrl(Sets::SET, $pid, 'new')) . '">' . $this->e($title) . '</a>';
            }
            $html .= '</div>';
        } else {
            $html .= '<p class="qw-muted">' . $this->e(T::__('To create a set, first create a folder in the page tree (page type "Folder") on which you may edit content.')) . '</p>';
        }
        if (!$sets) {
            $html .= '<p>' . $this->e(T::__('There are no own sets yet, or none in a folder you can reach.')) . '</p>';
        } else {
            $html .= '<div class="table-fit"><table class="table table-striped table-hover"><thead><tr><th>' . $this->e(T::__('Set')) . '</th><th>' . $this->e(T::__('Folder')) . '</th><th>'
                . $this->e(T::__('Courses')) . '</th><th>' . $this->e(T::__('Questions')) . '</th><th>' . $this->e(T::__('Translations')) . '</th><th>' . $this->e(T::__('Export')) . '</th></tr></thead><tbody>';
            foreach ($sets as $one) {
                $set = Sets::set($one['id']) ?? Sets::set($one['id'], 0);
                if ($set === null) {
                    // hidden: listed by name only
                    $html .= '<tr><td><a href="' . $this->e($this->editUrl(Sets::SET, $one['id'])) . '">' . $this->e($one['name']) . '</a> <span class="qw-muted">(' . $this->e(T::__('hidden')) . ')</span></td><td colspan="5"></td></tr>';
                    continue;
                }
                $page = BackendUtility::getRecord('pages', $set['pid'], 'title');
                $missing = $this->incomplete($set['id']);
                $levels = [];
                foreach (Sets::LEVELS as $level) {
                    $levels[] = Block::levelName($level) . ' ' . $set['levels'][$level];
                }
                $html .= '<tr><td><a href="' . $this->e($this->editUrl(Sets::SET, $set['id'])) . '"><b>' . $this->e($set['name']) . '</b></a><br><span class="qw-muted">' . $this->e($set['slug']) . '</span></td>'
                    . '<td><a href="' . $this->e($this->listUrl($set['pid'])) . '">' . $this->e((string)($page['title'] ?? '#' . $set['pid'])) . '</a></td>'
                    . '<td>' . count($set['courses']) . '</td><td><b>' . (int)$set['questions'] . '</b><br><span class="qw-muted">' . $this->e(implode(' · ', $levels)) . '</span>'
                    . ($missing > 0 ? '<br><span class="qw-warn">' . $this->e(T::n('%d incomplete', '%d incomplete', $missing)) . '</span>' : '') . '</td><td>';
                $states = self::translationStates($set);
                if (!$states) {
                    $html .= '<span class="qw-muted">–</span>';
                }
                $labels = ['complete' => T::__('translated'), 'partial' => T::__('partly'), 'missing' => T::__('missing')];
                $classes = ['complete' => 'qw-ok', 'partial' => 'qw-warn', 'missing' => 'qw-muted'];
                foreach ($states as $state) {
                    $html .= '<div>' . $this->e($state['title']) . ': <span class="' . $classes[$state['state']] . '">' . $this->e($labels[$state['state']]) . '</span></div>';
                }
                $html .= '</td><td><a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'json'])) . '">JSON</a> · '
                    . '<a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'csv'])) . '">CSV</a>';
                foreach ($states as $languageId => $state) {
                    if ($state['state'] !== 'missing') {
                        $html .= ' · <a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'csv', 'language' => $languageId])) . '">CSV ' . $this->e($state['title']) . '</a>';
                    }
                }
                $html .= '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '</div>' . $this->importCard($sets, $folders);
        return $html;
    }

    private function importCard(array $sets, array $folders): string
    {
        $preview = $this->kept((string)($this->request->getQueryParams()['preview'] ?? ''));
        $html = '<div class="qw-card" id="qwissit-import"><h2>' . $this->e(T::__('Import questions')) . '</h2>';
        if ($preview === null) {
            if (!$folders && !$sets) {
                return $html . '<p class="qw-muted">' . $this->e(T::__('To create a set, first create a folder in the page tree (page type "Folder") on which you may edit content.')) . '</p></div>';
            }
            $html .= str_replace('<form ', '<form enctype="multipart/form-data" ', $this->form('import', '<input type="hidden" name="MAX_FILE_SIZE" value="' . Import::MAX_BYTES . '">'
                . '<label for="qw-file">' . $this->e(T::__('File')) . '</label><input type="file" id="qw-file" name="file" accept=".csv,.txt,.tsv,.json,text/csv,application/json" required>'
                . '<button type="submit" class="btn btn-default">' . $this->e(T::__('Show preview')) . '</button>'
                . '<a href="' . $this->e($this->url(['action' => 'template'])) . '">' . $this->e(T::__('Download the template (CSV)')) . '</a>', 'qw-row'))
                . '<p class="qw-muted">' . $this->e(T::__('CSV from a spreadsheet or JSON of an export, at most 2 MB and 5,000 questions.') . ' '
                . T::f('Columns of the CSV: %s. The column correct names the right answers by their number, e.g. 2 or 1,3.', implode(', ', Import::COLUMNS))) . '</p>';
            return $html . '</div>';
        }
        [$token, $result] = $preview;
        $count = Import::count($result);
        $errors = count($result['errors']);
        $facts = [(string)($result['file'] ?? '')];
        if ($result['type'] === 'csv') {
            $names = [';' => T::__('semicolon'), ',' => T::__('comma'), "\t" => T::__('tab')];
            $facts[] = T::f('separated by %s', $names[$result['delimiter']] ?? $result['delimiter']);
        }
        $facts[] = (string)$result['encoding'];
        $facts[] = T::n('%d row', '%d rows', (int)$result['rows']);
        $html .= '<p>' . $this->e(T::__('Read:')) . ' <b>' . $this->e(implode(' · ', array_filter($facts))) . '</b></p>';
        $html .= '<p><span class="qw-ok">' . $this->e(T::n('%d question is taken over', '%d questions are taken over', $count)) . '</span>'
            . ($errors ? ' · <span class="qw-err">' . $this->e(T::n('%d row with an error', '%d rows with an error', $errors)) . '</span>' : '') . '</p>';
        if ($result['courses']) {
            $html .= '<div class="table-fit"><table class="table table-striped"><thead><tr><th>' . $this->e(T::__('Course')) . '</th>';
            foreach (Sets::LEVELS as $level) {
                $html .= '<th>' . $this->e(Block::levelName($level)) . '</th>';
            }
            $html .= '<th>' . $this->e(T::__('Together')) . '</th></tr></thead><tbody>';
            foreach ($result['courses'] as $course) {
                $per = array_count_values(array_column($course['questions'], 'level'));
                $html .= '<tr><td>' . $this->e($course['name']) . '</td>';
                foreach (Sets::LEVELS as $level) {
                    $html .= '<td>' . (empty($per[$level]) ? '–' : (int)$per[$level]) . '</td>';
                }
                $html .= '<td><b>' . count($course['questions']) . '</b></td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        if ($result['errors']) {
            $html .= '<div class="alert alert-danger"><b>' . $this->e(T::n('%d row is not taken over:', '%d rows are not taken over:', $errors)) . '</b><br>'
                . implode('<br>', array_map(fn($e) => $this->e($e[0] . ': ' . $e[1]), array_slice($result['errors'], 0, 200))) . ($errors > 200 ? '<br>…' : '') . '</div>';
        }
        if ($result['hints']) {
            $html .= '<div class="alert alert-warning">' . implode('<br>', array_map(fn($e) => $this->e($e[0] . ': ' . $e[1]), array_slice($result['hints'], 0, 200))) . '</div>';
        }
        $languages = array_keys((array)($result['set']['texts'] ?? []));
        if ($languages) {
            $html .= '<p class="qw-muted">' . $this->e(T::f('Translations in the file: %s. They go into the languages of the site with the same code.', implode(', ', $languages))) . '</p>';
        }
        // The language of the file against the default language of each site the file may go into.
        $notes = [];
        $writable = array_filter($sets, static fn($s) => Import::mayWrite($s['pid']));
        foreach (array_unique(array_merge(array_keys($folders), array_column($writable, 'pid'))) as $pid) {
            [$kind, $note] = Import::languageNote($result, (int)$pid);
            if ($note !== '') {
                $notes[$note] = $kind;
            }
        }
        if ($notes) {
            $html .= '<div class="alert ' . (in_array('mismatch', $notes, true) ? 'alert-warning' : 'alert-info') . '">'
                . implode('<br>', array_map(fn($n) => $this->e($n), array_keys($notes))) . '</div>';
        }
        if ($count === 0) {
            return $html . '<p><a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets'])) . '#qwissit-import">' . $this->e(T::__('Choose another file')) . '</a></p></div>';
        }
        $name = (string)($result['set']['name'] ?? '');
        $name = $name !== '' ? $name : ucfirst(trim((string)preg_replace('/[-_]+/', ' ', (string)pathinfo((string)($result['file'] ?? ''), PATHINFO_FILENAME))));
        $inner = '<input type="hidden" name="preview" value="' . $this->e($token) . '">';
        if ($folders) {
            $inner .= '<div class="qw-row"><label><input type="radio" name="target" value="new" checked> ' . $this->e(T::__('Create a new set')) . '</label>'
                . '<input type="text" name="name" class="form-control" style="max-width:300px" value="' . $this->e($name) . '" aria-label="' . $this->e(T::__('Name of the new set')) . '">'
                . '<select name="folder" class="form-select form-control" style="max-width:300px" aria-label="' . $this->e(T::__('Folder')) . '">';
            foreach ($folders as $pid => $title) {
                $inner .= '<option value="' . $pid . '">' . $this->e($title) . '</option>';
            }
            $inner .= '</select></div>';
        }
        if ($writable) {
            $inner .= '<div class="qw-row"><label><input type="radio" name="target" value="add"' . ($folders ? '' : ' checked') . '> ' . $this->e(T::__('Add to a set')) . '</label>'
                . '<span class="qw-muted">' . $this->e(T::__('(courses with the same name get the questions, others are created)')) . '</span></div>'
                . '<div class="qw-row"><label><input type="radio" name="target" value="replace"> ' . $this->e(T::__('Replace a set')) . '</label>'
                . '<span class="qw-muted">' . $this->e(T::__('(all its questions so far are deleted; courses with the same name keep their content elements)')) . '</span></div>'
                . '<div class="qw-row"><label for="qw-import-set">' . $this->e(T::__('Set')) . '</label><select id="qw-import-set" name="set" class="form-select form-control" style="max-width:320px">';
            foreach ($writable as $one) {
                $inner .= '<option value="' . (int)$one['id'] . '">' . $this->e($one['name']) . '</option>';
            }
            $inner .= '</select></div>';
        }
        $inner .= '<div class="qw-row"><button type="submit" class="btn btn-primary">' . $this->e(T::n('Save %d question', 'Save %d questions', $count)) . '</button>'
            . '<a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets'])) . '">' . $this->e(T::__('Cancel')) . '</a></div>';
        return $html . $this->form('importsave', $inner, 'qw-import') . '</div>';
    }

    // ----- Actions ----------------------------------------------------------------------------------------------------

    private static function dir(): string
    {
        $dir = Environment::getVarPath() . '/qwissit';
        if (!is_dir($dir)) {
            GeneralUtility::mkdir_deep($dir);
        }
        return $dir;
    }

    /** File of a kept preview of this backend user. */
    private function file(string $token): string
    {
        $user = (int)($GLOBALS['BE_USER']->user['uid'] ?? 0);
        $key = substr(hash_hmac('sha256', $user . '|' . $token, (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '')), 0, 32);
        return self::dir() . '/import-' . $key . '.json';
    }

    /** @return array{0:string,1:array}|null token and read file */
    private function kept(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $token)) {
            return null;
        }
        $file = $this->file($token);
        if (!is_file($file) || (int)filemtime($file) < time() - self::KEEP) {
            return null;
        }
        $result = json_decode((string)file_get_contents($file), true);
        return is_array($result) ? [$token, $result] : null;
    }

    /** Remove previews older than an hour. */
    private static function clean(): void
    {
        foreach (glob(self::dir() . '/import-*.json') ?: [] as $file) {
            if ((int)@filemtime($file) < time() - self::KEEP) {
                @unlink($file);
            }
        }
    }

    /** Upload: read the file and keep what was read for the preview. @return array{0:string,1:string} token, fatal error */
    public function upload(): array
    {
        self::clean();
        $file = $this->request->getUploadedFiles()['file'] ?? null;
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $error = $file instanceof UploadedFileInterface ? $file->getError() : UPLOAD_ERR_NO_FILE;
            return ['', in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? T::__('The file is larger than 2 MB.') : T::__('Please choose a file.')];
        }
        // PSR-7 UploadedFileInterface::getSize(), not the icon sizes the scanner thinks of.
        // @extensionScannerIgnoreLine
        if ((int)$file->getSize() > Import::MAX_BYTES) {
            return ['', T::__('The file is larger than 2 MB.')];
        }
        $name = (string)$file->getClientFilename();
        $result = Import::parse((string)$file->getStream(), $name);
        if ($result['fatal'] !== '') {
            return ['', (string)$result['fatal']];
        }
        $result['file'] = (string)preg_replace('/[^A-Za-z0-9._ -]/u', '', basename($name));
        $token = bin2hex(random_bytes(12));
        file_put_contents($this->file($token), (string)json_encode($result, JSON_UNESCAPED_UNICODE));
        return [$token, ''];
    }

    /** Save a kept preview. @return array{0:bool,1:string} ok, message */
    public function save(): array
    {
        $post = (array)$this->request->getParsedBody();
        $kept = $this->kept((string)($post['preview'] ?? ''));
        $target = (string)($post['target'] ?? '');
        if ($kept === null || !in_array($target, ['new', 'add', 'replace'], true)) {
            return [false, T::__('The preview has expired. Please choose the file again.')];
        }
        [$token, $result] = $kept;
        [$setId, $hints] = Import::apply($result, $target, (int)($post['set'] ?? 0), (int)($post['folder'] ?? 0), (string)($post['name'] ?? ''));
        @unlink($this->file($token));
        if ($setId <= 0) {
            return [false, implode(' ', $hints)];
        }
        \Makewert\Qwissit\Frontend\PageCache::flushElementPages();
        return [true, trim(T::n('%d question saved.', '%d questions saved.', Import::count($result)) . ' ' . implode(' ', $hints))];
    }

    /** Download a set as JSON or CSV (in a language of the site), or the template. */
    public function download(string $format): ResponseInterface
    {
        if ($format === 'template') {
            return $this->send('qwissit-template.csv', 'text/csv', Import::csv(Import::templateRows(), Import::exportDelimiter()));
        }
        $params = $this->request->getQueryParams();
        $setId = (int)($params['set'] ?? 0);
        $set = Sets::row($setId);
        $readable = false;
        foreach (Sets::all() as $one) {
            $readable = $readable || $one['id'] === $setId;
        }
        if ($set === null || !$readable) {
            return $this->send('error.txt', 'text/plain', T::__('Set not found.'), 404);
        }
        $slug = (string)$set['slug'] !== '' ? (string)$set['slug'] : 'set-' . $setId;
        if ($format === 'json') {
            return $this->send('qwissit-' . $slug . '.json', 'application/json', (string)json_encode(Import::toJson($setId, $this->host()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $languageId = (int)($params['language'] ?? 0);
        $languages = Import::languages((int)$set['pid']);
        $languageId = isset($languages[$languageId]) ? $languageId : 0;
        $suffix = $languageId > 0 ? '-' . $languages[$languageId]['code'] : '';
        return $this->send('qwissit-' . $slug . $suffix . '.csv', 'text/csv', Import::csv(Import::toRows($setId, $languageId, $this->host()) ?? [], Import::exportDelimiter()));
    }

    private function send(string $name, string $type, string $body, int $status = 200): ResponseInterface
    {
        $response = new Response('php://temp', $status, [
            'Content-Type' => $type . '; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $name) . '"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->getBody()->write($body);
        return $response;
    }
}
