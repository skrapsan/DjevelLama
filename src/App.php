<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Controllers\{AccountController, AdminController, BackupController, CalendarController, CampaignController, EmailController, ExportController, FieldController, FightController, ImageController, ImportController, InstallController, JournalController, LibraryController, MapController, MentionController, NewsController, NoteController, PackController, PictureController, ProviderController, SignUpController, TableController, TalkController, TemplateController, ThemeController, ThemePackageController, TodoController, TrashController, WikiController, WorldController};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{CampaignDate, Fields, ImageStore, Journal, Markdown, Mentions, NoteStore, Reveals, Templates, Trash, WorldFiles};
use DjevelLama\Tables\TableStore;

final class App
{
    /** URL prefix when installed in a subfolder, without a trailing slash. */
    public static string $base = '';

    public Db $db;
    public Auth $auth;
    public Settings $settings;
    public Mailer $mail;
    public Captcha $captcha;
    public EmailLinks $links;
    public Providers $providers;
    public Identities $identities;
    public SignUps $signUps;
    public NoteStore $notes;
    public Trash $trash;
    public Reveals $reveals;
    public Mentions $mentions;
    public ImageStore $images;
    public Templates $templates;
    public Fields $fields;
    public WorldFiles $worldFiles;
    public Journal $journal;
    public Talk $talk;
    public Backup $backup;
    public Todo $todo;
    public Offers $offers;
    public TableStore $tables;
    public ThemeStore $themes;
    public ThemePackages $packages;
    public WorldTrash $worldTrash;
    public CampaignDate $date;
    public Markdown $markdown;
    public string $dataDir;

    private const ROUTES = [
        ['GET', '/', CampaignController::class, 'dashboard'],
        ['GET', '/login', AccountController::class, 'loginForm'],
        ['POST', '/login', AccountController::class, 'login'],
        ['POST', '/logout', AccountController::class, 'logout'],
        ['GET', '/account', AccountController::class, 'account'],
        ['POST', '/account', AccountController::class, 'changePassword'],
        ['POST', '/account/email', EmailController::class, 'change'],
        ['GET', '/email/([a-f0-9]{48})', EmailController::class, 'confirmForm'],
        ['POST', '/email/([a-f0-9]{48})', EmailController::class, 'confirm'],
        ['GET', '/forgot', EmailController::class, 'forgotForm'],
        ['POST', '/forgot', EmailController::class, 'forgot'],
        ['GET', '/reset/([a-f0-9]{48})', EmailController::class, 'resetForm'],
        ['POST', '/reset/([a-f0-9]{48})', EmailController::class, 'reset'],
        ['GET', '/sign-up', SignUpController::class, 'form'],
        ['POST', '/sign-up', SignUpController::class, 'ask'],
        ['GET', '/sign-up/([a-f0-9]{48})', SignUpController::class, 'confirmForm'],
        ['POST', '/sign-up/([a-f0-9]{48})', SignUpController::class, 'confirm'],
        ['POST', '/admin/sign-up', SignUpController::class, 'switch'],
        ['POST', '/admin/sign-up/(\d+)', SignUpController::class, 'decide'],
        ['GET', '/login/(google|discord)', ProviderController::class, 'start'],
        ['GET', '/login/(google|discord)/back', ProviderController::class, 'back'],
        ['GET', '/welcome', ProviderController::class, 'welcomeForm'],
        ['POST', '/welcome', ProviderController::class, 'welcome'],
        ['POST', '/account/login/(google|discord)', ProviderController::class, 'change'],
        ['POST', '/admin/login/(google|discord)', ProviderController::class, 'keys'],
        ['GET', '/captcha', EmailController::class, 'captcha'],
        ['POST', '/admin/email', EmailController::class, 'settings'],
        ['GET', '/picture/([a-f0-9]{24})', PictureController::class, 'show'],
        ['POST', '/account/picture', PictureController::class, 'change'],
        ['POST', '/admin/users/(\d+)/picture', PictureController::class, 'remove'],
        ['GET', '/logo/([a-f0-9]{24})', PictureController::class, 'logo'],
        ['POST', '/([cw]/[a-z0-9-]+)/picture', PictureController::class, 'changeLogo'],
        ['POST', '/navigation', AccountController::class, 'navigation'],
        ['POST', '/visual-editor', AccountController::class, 'editor'],
        ['GET', '/invite/([a-f0-9]{48})', AccountController::class, 'inviteForm'],
        ['POST', '/invite/([a-f0-9]{48})', AccountController::class, 'acceptInvite'],
        ['GET', '/admin', AdminController::class, 'index'],
        ['GET', '/admin/backups', BackupController::class, 'index'],
        ['POST', '/admin/backups', BackupController::class, 'change'],
        ['POST', '/admin/backups/(' . Backup::ID . ')', BackupController::class, 'one'],
        ['POST', '/admin/users', AdminController::class, 'createUser'],
        ['POST', '/admin/users/(\d+)', AdminController::class, 'updateUser'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables', TableController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables', TableController::class, 'answer'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/npc', TableController::class, 'npc'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables/npc', TableController::class, 'changeNpc'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/encounter', TableController::class, 'encounter'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables/encounter', TableController::class, 'changeEncounter'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/ancestries', TableController::class, 'ancestries'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables/ancestries', TableController::class, 'saveAncestries'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/new', TableController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables/new', TableController::class, 'save'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/edit/([a-z0-9-]+)', TableController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/tables/edit/([a-z0-9-]+)', TableController::class, 'save'],
        ['GET', '/([cw]/[a-z0-9-]+)/tables/roll/([a-z0-9-]+)', TableController::class, 'roll'],
        ['POST', '/([cw]/[a-z0-9-]+)/theme', ThemeController::class, 'place'],
        // Without a file ending, since those get no session, and some web hosts keep such files for everyone.
        ['GET', '/([cw]/[a-z0-9-]+|wiki/[a-z0-9-]+)/theme/css/([a-z0-9-]+)', ThemeController::class, 'css'],
        ['GET', '/([cw]/[a-z0-9-]+|wiki/[a-z0-9-]+)/theme/picture/([a-z0-9-]+)', ThemeController::class, 'picture'],
        ['GET', '/([cw]/[a-z0-9-]+)/theme/new', ThemeController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/theme/new', ThemeController::class, 'save'],
        ['POST', '/([cw]/[a-z0-9-]+)/theme/preview', ThemeController::class, 'preview'],
        ['GET', '/([cw]/[a-z0-9-]+)/theme/edit/([a-z0-9-]+)', ThemeController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/theme/edit/([a-z0-9-]+)', ThemeController::class, 'save'],
        ['GET', '/theme/([a-z0-9-]+)/(css|[0-9a-f]{16})', ThemePackageController::class, 'file'],
        ['GET', '/admin/themes', ThemePackageController::class, 'index'],
        ['POST', '/admin/themes', ThemePackageController::class, 'install'],
        ['GET', '/admin/themes/example/([a-z-]+)', ThemePackageController::class, 'example'],
        ['POST', '/admin/themes/([a-z0-9-]+)/remove', ThemePackageController::class, 'remove'],
        ['POST', '/account/theme', ThemeController::class, 'own'],
        ['POST', '/admin/theme', ThemeController::class, 'site'],
        ['POST', '/todo', TodoController::class, 'change'],
        ['GET', '/worlds/deleted', WorldController::class, 'deleted'],
        ['POST', '/worlds/deleted/(\d+)', WorldController::class, 'decideDeleted'],
        ['GET', '/(w/[a-z0-9-]+)/delete', WorldController::class, 'deleteForm'],
        ['POST', '/(w/[a-z0-9-]+)/delete', WorldController::class, 'delete'],
        ['GET', '/worlds/new', WorldController::class, 'createForm'],
        ['POST', '/worlds/new', WorldController::class, 'create'],
        ['GET', '/libraries/new', WorldController::class, 'libraryForm'],
        ['POST', '/libraries/new', WorldController::class, 'createLibrary'],
        ['POST', '/(w/[a-z0-9-]+)/share', WorldController::class, 'share'],
        ['GET', '/(c/[a-z0-9-]+)/rules', LibraryController::class, 'index'],
        ['POST', '/(c/[a-z0-9-]+)/rules', LibraryController::class, 'change'],
        // A library as a campaign sees it. Everything that changes the library itself is left out.
        ['GET', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)', LibraryController::class, 'home'],
        ['GET', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/type/([a-z]+)', NoteController::class, 'index'],
        ['GET', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/note/([a-z0-9]{12})', NoteController::class, 'show'],
        ['GET', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/note/([a-z0-9]{12})/print', NoteController::class, 'paper'],
        ['GET', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/image/([a-z0-9]{12})', ImageController::class, 'show'],
        ['POST', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/note/([a-z0-9]{12})/reveal', NoteController::class, 'reveal'],
        ['POST', '/(c/[a-z0-9-]+/rules/[a-z0-9-]+)/note/([a-z0-9]{12})/copy', LibraryController::class, 'copy'],
        ['GET', '/(w/[a-z0-9-]+)/settings', WorldController::class, 'settings'],
        ['POST', '/(w/[a-z0-9-]+)/settings', WorldController::class, 'updateSettings'],
        ['POST', '/(w/[a-z0-9-]+)/wiki', WorldController::class, 'wiki'],
        ['GET', '/wiki', WikiController::class, 'index'],
        ['GET', '/wiki/([a-z0-9-]+(?:/c/[a-z0-9-]+)?)', WikiController::class, 'home'],
        ['GET', '/wiki/([a-z0-9-]+(?:/c/[a-z0-9-]+)?)/note/([a-z0-9]{12})', WikiController::class, 'show'],
        ['GET', '/wiki/([a-z0-9-]+(?:/c/[a-z0-9-]+)?)/image/([a-z0-9]{12})', WikiController::class, 'image'],
        ['GET', '/wiki/([a-z0-9-]+(?:/c/[a-z0-9-]+)?)/timeline', WikiController::class, 'timeline'],
        ['GET', '/wiki/([a-z0-9-]+)/search', WikiController::class, 'search'],
        ['POST', '/(w/[a-z0-9-]+)/editors', WorldController::class, 'addEditor'],
        ['POST', '/(w/[a-z0-9-]+)/editors/(\d+)', WorldController::class, 'removeEditor'],
        ['GET', '/campaigns/new', CampaignController::class, 'createForm'],
        ['POST', '/campaigns/new', CampaignController::class, 'create'],
        ['GET', '/([cw]/[a-z0-9-]+)', CampaignController::class, 'home'],
        ['GET', '/(c/[a-z0-9-]+)/settings', CampaignController::class, 'settings'],
        ['POST', '/(c/[a-z0-9-]+)/settings', CampaignController::class, 'updateSettings'],
        ['POST', '/(c/[a-z0-9-]+)/members/(\d+)', CampaignController::class, 'updateMember'],
        ['POST', '/(c/[a-z0-9-]+)/invites', CampaignController::class, 'createInvite'],
        ['POST', '/(c/[a-z0-9-]+)/offers/(\d+)', CampaignController::class, 'withdrawOffer'],
        ['POST', '/(c/[a-z0-9-]+)/archive', CampaignController::class, 'archive'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/library', LibraryController::class, 'give'],
        ['POST', '/offers/([a-z0-9-]+)', CampaignController::class, 'answerOffer'],
        ['POST', '/(c/[a-z0-9-]+)/news', NewsController::class, 'read'],
        ['GET', '/(c/[a-z0-9-]+)/journal', JournalController::class, 'index'],
        ['GET', '/(c/[a-z0-9-]+)/journal/new', JournalController::class, 'form'],
        ['POST', '/(c/[a-z0-9-]+)/journal/new', JournalController::class, 'save'],
        ['GET', '/(c/[a-z0-9-]+)/journal/names', JournalController::class, 'names'],
        ['GET', '/(c/[a-z0-9-]+)/journal/([a-z0-9]{12})', JournalController::class, 'show'],
        ['GET', '/(c/[a-z0-9-]+)/journal/([a-z0-9]{12})/edit', JournalController::class, 'form'],
        ['POST', '/(c/[a-z0-9-]+)/journal/([a-z0-9]{12})/edit', JournalController::class, 'save'],
        ['POST', '/(c/[a-z0-9-]+)/journal/([a-z0-9]{12})/delete', JournalController::class, 'delete'],
        ['GET', '/(c/[a-z0-9-]+)/messages', TalkController::class, 'messages'],
        ['POST', '/(c/[a-z0-9-]+)/messages', TalkController::class, 'send'],
        ['GET', '/(c/[a-z0-9-]+)/messages/(\d+)', TalkController::class, 'messages'],
        ['POST', '/(c/[a-z0-9-]+)/messages/(\d+)', TalkController::class, 'send'],
        ['POST', '/(c/[a-z0-9-]+(?:/rules/[a-z0-9-]+)?)/note/([a-z0-9]{12})/comments', TalkController::class, 'comment'],
        ['POST', '/(c/[a-z0-9-]+(?:/rules/[a-z0-9-]+)?)/note/([a-z0-9]{12})/comments/(\d+)', TalkController::class, 'comment'],
        ['GET', '/(c/[a-z0-9-]+)/fight', FightController::class, 'show'],
        ['GET', '/(c/[a-z0-9-]+)/fight/now', FightController::class, 'now'],
        ['POST', '/(c/[a-z0-9-]+)/fight', FightController::class, 'start'],
        ['POST', '/(c/[a-z0-9-]+)/fight/change', FightController::class, 'change'],
        ['GET', '/([cw]/[a-z0-9-]+)/trash', TrashController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/trash', TrashController::class, 'empty'],
        ['GET', '/([cw]/[a-z0-9-]+)/trash/([\da-f-]{24})', TrashController::class, 'picture'],
        ['POST', '/([cw]/[a-z0-9-]+)/trash/([\da-f-]{24})/restore', TrashController::class, 'restore'],
        ['POST', '/([cw]/[a-z0-9-]+)/trash/([\da-f-]{24})/remove', TrashController::class, 'remove'],
        ['GET', '/import', ImportController::class, 'form'],
        ['POST', '/import', ImportController::class, 'upload'],
        ['GET', '/import/([a-f0-9]{24})', ImportController::class, 'preview'],
        ['POST', '/import/([a-f0-9]{24})', ImportController::class, 'import'],
        ['POST', '/([cw]/[a-z0-9-]+)/reindex', CampaignController::class, 'reindex'],
        ['GET', '/(c/[a-z0-9-]+)/export/mine', ExportController::class, 'ownForm'],
        ['POST', '/(c/[a-z0-9-]+)/export/mine', ExportController::class, 'makeOwn'],
        ['GET', '/([cw]/[a-z0-9-]+)/packs', PackController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/packs', PackController::class, 'make'],
        ['POST', '/([cw]/[a-z0-9-]+)/packs/upload', PackController::class, 'upload'],
        ['GET', '/([cw]/[a-z0-9-]+)/packs/([a-f0-9]{24})', PackController::class, 'preview'],
        ['POST', '/([cw]/[a-z0-9-]+)/packs/([a-f0-9]{24})', PackController::class, 'add'],
        ['GET', '/([cw]/[a-z0-9-]+)/export', ExportController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/export', ExportController::class, 'make'],
        ['POST', '/(c/[a-z0-9-]+)/view-as', CampaignController::class, 'viewAs'],
        ['GET', '/([cw]/[a-z0-9-]+)/templates', TemplateController::class, 'index'],
        ['GET', '/([cw]/[a-z0-9-]+)/templates/([a-z]+)', TemplateController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/templates/([a-z]+)', TemplateController::class, 'save'],
        ['GET', '/([cw]/[a-z0-9-]+)/fields', FieldController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/fields', FieldController::class, 'create'],
        ['GET', '/([cw]/[a-z0-9-]+)/fields/([a-z0-9-]{2,20})', FieldController::class, 'show'],
        ['POST', '/([cw]/[a-z0-9-]+)/fields/([a-z0-9-]{2,20})', FieldController::class, 'update'],
        ['GET', '/([cw]/[a-z0-9-]+)/fields/([a-z0-9-]{2,20})/([a-z]+)', FieldController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/fields/([a-z0-9-]{2,20})/([a-z]+)', FieldController::class, 'save'],
        ['GET', '/([cw]/[a-z0-9-]+)/search', NoteController::class, 'search'],
        ['GET', '/([cw]/[a-z0-9-]+)/images', ImageController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/images', ImageController::class, 'upload'],
        ['GET', '/([cw]/[a-z0-9-]+)/image/([a-z0-9]{12})', ImageController::class, 'show'],
        ['POST', '/([cw]/[a-z0-9-]+)/image/([a-z0-9]{12})/delete', ImageController::class, 'delete'],
        ['GET', '/([cw]/[a-z0-9-]+)/names', NoteController::class, 'names'],
        ['POST', '/([cw]/[a-z0-9-]+)/preview', NoteController::class, 'preview'],
        ['GET', '/([cw]/[a-z0-9-]+)/type/([a-z]+)', NoteController::class, 'index'],
        ['GET', '/([cw]/[a-z0-9-]+)/new', NoteController::class, 'createForm'],
        ['POST', '/([cw]/[a-z0-9-]+)/new', NoteController::class, 'create'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})', NoteController::class, 'show'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/print', NoteController::class, 'paper'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/edit', NoteController::class, 'editForm'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/edit', NoteController::class, 'update'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/delete', NoteController::class, 'delete'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/reveal', NoteController::class, 'reveal'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/move', NoteController::class, 'move'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/pin', MapController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/pin', MapController::class, 'save'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/pin/(p[0-9a-f]{6})', MapController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/pin/(p[0-9a-f]{6})', MapController::class, 'save'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/pin/(p[0-9a-f]{6})/delete', MapController::class, 'delete'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/calendar', CalendarController::class, 'form'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/calendar', CalendarController::class, 'save'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/calendar/start', CalendarController::class, 'start'],
        ['POST', '/(c/[a-z0-9-]+)/note/([a-z0-9]{12})/date', CalendarController::class, 'setDate'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/link', CalendarController::class, 'linkForm'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/link', CalendarController::class, 'link'],
        ['GET', '/([cw]/[a-z0-9-]+)/timeline', CalendarController::class, 'timeline'],
        ['POST', '/(c/[a-z0-9-]+)/date', CalendarController::class, 'moveDate'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/mentions', MentionController::class, 'index'],
        ['POST', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/mentions', MentionController::class, 'link'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/history', NoteController::class, 'history'],
        ['GET', '/([cw]/[a-z0-9-]+)/note/([a-z0-9]{12})/history/([0-9a-f-]+)', NoteController::class, 'revision'],
    ];

    public function __construct(private string $root)
    {
        $this->dataDir = $root . '/data';
    }

    public function run(): void
    {
        $path = $this->requestPath();
        $method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
        $this->sendHeaders();
        if (preg_match('/\.\w{2,5}$/', $path)) {
            // A missing file, such as an icon the browser guessed at. It must not get a session:
            // the new cookie could replace the one that belongs to an open form.
            http_response_code(404);
            return;
        }
        try {
            if (!WebRoot::repair($this->root)) {
                throw new HttpError(500, 'The file .htaccess is missing from the DjevelLama folder, and the server may not create it. Upload it, or copy src/htaccess.txt to the main folder and rename it .htaccess.');
            }
            if ($method === 'GET' && preg_match('#^/public(/.*)?$#D', $path, $m)) {
                throw new Redirect($m[1] ?? '/'); // the site used to live in public/
            }
            $configFile = $this->root . '/config/config.php';
            $installed = is_file($configFile);
            if ($installed) {
                $config = require $configFile;
                $this->dataDir = $config['data_dir'] ?? $this->dataDir;
            }
            $this->startSession();
            if ($method === 'POST' && !hash_equals($_SESSION['csrf'], self::post('_csrf')) && !self::isSameOrigin()) {
                throw new HttpError(400, 'This form has expired. Go back, reload the page and try again.');
            }
            if (!$installed) {
                if ($path !== '/install') {
                    throw new Redirect('/install');
                }
                (new InstallController($this, $this->root))->{$method === 'POST' ? 'install' : 'form'}();
                return;
            }
            $this->db = new Db($config['db']);
            (new Migrator($this->db, $this->dataDir))->migrateIfNeeded();
            $this->auth = new Auth($this->db);
            $this->settings = new Settings($this->db);
            if (($config['https'] ?? true) !== false) {
                $this->secure($method, is_string($config['https'] ?? null) ? $config['https'] : '');
            }
            $this->mail = new Mailer($this->settings);
            $this->captcha = new Captcha($this->settings);
            $this->links = new EmailLinks($this->db, $this->mail, $this->auth);
            $this->providers = new Providers($this->settings);
            $this->identities = new Identities($this->db, $this->links);
            $this->signUps = new SignUps($this->db, $this->settings, $this->mail, $this->auth, $this->identities);
            $this->markdown = new Markdown();
            $files = $this->worldFiles = new WorldFiles($this->dataDir);
            $this->fields = new Fields($this->db, $files);
            $this->images = new ImageStore($this->db, $files);
            $this->templates = new Templates($files, $this->fields);
            $this->notes = new NoteStore($this->db, $this->markdown, $files, $this->images);
            $this->mentions = new Mentions($this->db, $this->notes, $this->markdown);
            $this->reveals = new Reveals($this->db);
            $this->journal = new Journal($this->db, $files);
            $this->offers = new Offers($this->db, $this->journal);
            $this->talk = new Talk($this->db);
            $this->trash = new Trash($this->db, $files, $this->notes);
            $this->todo = new Todo($this->db);
            $this->tables = new TableStore($files);
            $this->themes = new ThemeStore($files);
            $this->packages = new ThemePackages($this->dataDir);
            $this->worldTrash = new WorldTrash($this->db, $files, $this->dataDir);
            $this->date = new CampaignDate($this->db, $this->notes);
            $this->backup = new Backup($this->db, $this->settings, $files, $this->dataDir);
            if ($method === 'GET' && $this->backup->isDue()) {
                $this->backUpLater();
            }
            $this->dispatch($method, $path);
        } catch (Redirect $r) {
            header('Location: ' . ($r->external ? '' : self::$base) . $r->path, true, 303);
        } catch (HttpError $err) {
            http_response_code($err->status);
            $this->render('error', ['title' => $err->status === 404 ? 'Page not found' : 'That did not work', 'message' => $err->getMessage()]);
        } catch (\Throwable $err) {
            error_log((string) $err);
            http_response_code(500);
            $this->render('error', ['title' => 'Something broke on the server', 'message' => 'The details are in data/logs/error.log.']);
        }
    }

    private function dispatch(string $method, string $path): void
    {
        foreach (self::ROUTES as [$m, $pattern, $class, $action]) {
            if ($m === $method && preg_match('#^' . $pattern . '$#D', $path, $args)) {
                (new $class($this))->$action(...array_slice($args, 1));
                return;
            }
        }
        throw self::notFound();
    }

    /** Makes the scheduled backup once the visitor has their page. */
    private function backUpLater(): void
    {
        ob_start();
        register_shutdown_function(function (): void {
            session_write_close();
            ignore_user_abort(true);
            set_time_limit(0);
            if (!headers_sent() && ob_get_level() === 1) {
                // Tells the browser that the page is complete, where the server cannot do it itself.
                header('Content-Length: ' . ob_get_length());
                if (function_exists('apache_setenv')) {
                    apache_setenv('no-gzip', '1');
                }
                header('Connection: close');
            }
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
            foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
                if (function_exists($finish)) {
                    $finish();
                }
            }
            try {
                $this->backup->runSchedule();
            } catch (\Throwable $e) {
                error_log('The scheduled backup failed. ' . $e);
            }
        });
    }

    private function requestPath(): string
    {
        $path = rawurldecode((string) parse_url('http://x' . $_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        if (realpath(dirname($_SERVER['SCRIPT_FILENAME'])) !== realpath($this->root)) {
            $base = preg_replace('#/public$#', '', $base); // public/index.php, left over from an early version
        }
        self::$base = $base;
        return '/' . trim(substr($path, strlen($base)), '/');
    }

    /** Opens the page over HTTPS and at the one address of the site instead, if that works. A form that is sent is taken care of first, so that nothing written is lost. */
    private function secure(string $method, string $chosen): void
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $https = new Https($this->settings, $chosen);
        if (self::isHttps() && ($this->auth->user()['is_admin'] ?? false)) {
            $https->works($host);
        }
        if ($method === 'GET' && ($to = $https->instead($host)) !== null && (!self::isHttps() || $to !== strtolower($host))) {
            throw new Redirect("https://$to" . ($_SERVER['REQUEST_URI'] ?? '/'), true);
        }
    }

    private function startSession(): void
    {
        $dir = $this->dataDir . '/sessions';
        if (is_dir($dir) || @mkdir($dir, 0700, true)) {
            session_save_path($dir);
        }
        // Separate names, because a browser that holds the HTTPS cookie refuses to store
        // one with the same name over HTTP, and every form would then seem expired.
        session_name(self::isHttps() ? '__Secure-djevellama' : 'djevellama');
        session_start([
            'cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => self::isHttps(),
            'cookie_path' => self::$base . '/', 'use_strict_mode' => true,
            'gc_maxlifetime' => 60 * 60 * 12, 'gc_probability' => 1, 'gc_divisor' => 100,
        ]);
        $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
    }

    public static function isHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '';
    }

    /**
     * True when the browser vouches that the form was sent from this site. Web pages cannot
     * fake these headers. It lets a form work after its session is gone, which is common on
     * phones, where old tabs are brought back long after they were loaded.
     */
    private static function isSameOrigin(): bool
    {
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
            return $_SERVER['HTTP_SEC_FETCH_SITE'] === 'same-origin';
        }
        return ($_SERVER['HTTP_ORIGIN'] ?? '') === (self::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
    }

    private function sendHeaders(): void
    {
        self::allowForms([]);
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow'); // also for pictures, which cannot say so themselves
        header('Cache-Control: private, no-store');
    }

    /** @param list<string> $origins other sites that forms on this page may lead to */
    public static function allowForms(array $origins): void
    {
        header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; object-src 'none'; base-uri 'none'; form-action " . implode(' ', ["'self'", ...$origins]) . "; frame-ancestors 'none'");
    }

    // ---- Helpers for controllers ----------------------------------------

    public function render(string $template, array $vars = [], string $layout = 'layout'): void
    {
        $vars += ['title' => 'DjevelLama', 'user' => isset($this->auth) ? $this->auth->user() : null, 'ctx' => null];
        $vars += ['theme' => isset($this->settings) && self::query('theme') !== 'none' ? $this->theme($vars['ctx'], $this->themeOf($vars['ctx'], $vars['user']))['css'] : ''];
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        extract($vars);
        ob_start();
        require $this->root . "/templates/$template.php";
        $content = ob_get_clean();
        require $this->root . "/templates/$layout.php";
    }

    /** What the administrators have chosen. An error page is shown with the plain look if even the database fails. */
    public function siteTheme(): string
    {
        try {
            return $this->settings->get('theme') ?: Themes::PLAIN;
        } catch (\PDOException) {
            return Themes::PLAIN;
        }
    }

    /** The theme that a page of a campaign or world has for someone, or for everyone who has not chosen their own. */
    public function themeOf(?array $ctx, ?array $user): string
    {
        $c = $ctx['campaign'] ?? $ctx;
        return Themes::for($c, $user, $this->siteTheme(), fn ($id) => $this->hasTheme($c, $id));
    }

    /** Whether a theme exists and can be chosen for a campaign or world, or without one for the site and for oneself. */
    public function hasTheme(?array $c, mixed $id): bool
    {
        return Themes::valid($id) || (($pack = Themes::pack($id)) !== null && $this->packages->get($pack) !== null)
            || (isset($c['world_id']) && ($own = Themes::own($id)) !== null && $this->themes->get($c, $own) !== null);
    }

    /** What to call a theme, its style sheet, and the colours of one that was made here. @return array{name:string,like:string,css:string,colours:?array} */
    public function theme(?array $ctx, string $id): array
    {
        $c = $ctx['campaign'] ?? $ctx;
        if (($pack = Themes::pack($id)) !== null && ($t = $this->packages->get($pack)) !== null) {
            return ['name' => $t['name'], 'like' => $t['about'], 'css' => url("/theme/$pack/css") . '?v=' . $t['version'], 'colours' => $t['light']];
        }
        $own = Themes::own($id);
        $t = $own === null || !isset($c['world_id']) ? null : $this->themes->get($c, $own);
        if ($t === null) {
            [$name, $like] = Themes::ALL[$id] ?? Themes::ALL[Themes::PLAIN];
            return ['name' => $name, 'like' => $like, 'css' => Themes::css($id), 'colours' => null];
        }
        return ['name' => $t['name'], 'like' => "Made for {$c['world_name']}", 'css' => url('/' . ($c['main_path'] ?? $c['path']) . "/theme/css/$own") . '?v=' . substr($t['hash'], 0, 12), 'colours' => $t[$t['mode'] === 'dark' ? 'dark' : 'light']];
    }

    /** A template on its own, without a page around it. */
    public function part(string $template, array $vars): string
    {
        extract($vars);
        ob_start();
        require $this->root . "/templates/$template.php";
        return (string) ob_get_clean();
    }

    public static function post(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    public static function query(string $key): string
    {
        return is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
    }

    /** Sends the user back to the campaign page they came from. */
    /** What is inside the to-do panel, for a page about this campaign or world, or about none. */
    public function todoPanel(?array $home, string $problem = ''): void
    {
        $user = $this->auth->user();
        require $this->root . '/templates/todo.php';
    }

    public static function back(): Redirect
    {
        $back = self::post('back');
        return new Redirect(preg_match('#^/[cw]/[\w/?=&%.+-]+$#D', $back) ? $back : '/');
    }

    public static function flash(string $message): void
    {
        $_SESSION['flash'] = $message;
    }

    public static function notFound(): HttpError
    {
        return new HttpError(404, 'It may have been moved or deleted, or you may not have access to it.');
    }
}
