# Architecture

## Files are the truth, the database is an index

```
data/worlds/<world>/Locations/Harbour Inn.md            shared by every campaign in the world
data/worlds/<world>/campaigns/<campaign>/Sessions/…     belongs to one campaign
data/worlds/<world>/images/…                             pictures; campaigns have their own images folder too
data/worlds/<world>/.journals/<campaign>/<id>.md         journal entries, with their writer and readers at the top
data/worlds/<world>/.fields/<set>.yaml                   its own sets of fields, and changes to the ready-made ones
data/themes/<theme>/                                  installed theme packages
data/worlds/<world>/.themes/<theme>.yaml                themes made for the world, with their pictures
data/worlds/<world>/.tables/<table>.yaml                its own random tables, changes to the ready-made ones, and ancestries.yaml
data/worlds/<world>/.history/<note id>/…                the 50 latest earlier versions
data/worlds/<world>/.trash/<time>-<random>/…            a deleted note or picture, and info.json with its old path
```

Each note is Markdown with YAML properties at the top. File names match titles, so a world folder also opens as an Obsidian vault. After changing files outside DjevelLama, use **Rebuild index**. It skips files it cannot use and tells which, and never takes a file it may not read for an empty one.

The tables `notes`, `note_names`, `note_links`, `note_images`, `note_chunks`, `note_dates`, `note_stats`, `images` and `journal` can be rebuilt from the files. Accounts, memberships, invites, reveals, comments, messages and each campaign's current date exist only in the database.

The early specification ZIP in this repository describes XML as the source of truth. That was replaced by Markdown.

## Who sees what

`src/Notes/Viewer.php` makes every visibility decision, from the rows in `reveals`: campaign, note, secret (empty for the note itself) and user (0 for the whole party).

- A secret is visible only if its note, and every secret around it, is visible too.
- `src/Notes/Secrets.php` hides more when markup is unclear. An unclosed secret runs to the end of the note.
- `Mentions` finds text that could be a link. It only offers a place if the note looks the same to readers with the link in it, so code, web addresses and other links are left alone.
- Links and searchable text are stored per secret, so backlinks and search obey the same rules.
- `src/Notes/Hints.php` removes unfilled template lines. Use it before showing or indexing the text of a note.
- `src/Notes/ImageStore.php` opens a picture for a player only if a passage they can see shows it. Addresses use a random id, since file names can be spoilers.
- `src/Notes/Pins.php` reads a map's pins from its file. A pin that names a note is left out for players who cannot see that note, label included. A pin marked `hidden` also needs a row in `reveals`, with the pin's id as the secret.
- `src/Notes/CampaignDate.php` gives a campaign's current date only to those who can see the calendar's note. The same goes for the date of a note, `src/Notes/NoteDate.php`, which also needs the note itself to be visible. `src/Notes/SameDay.php` converts between calendars, and `CampaignDate::linked()` leaves out those the viewer cannot see. `src/Notes/Calendar.php` does the arithmetic.
- `src/Notes/Fields.php` has the sets of fields for game systems, and `src/Notes/Systems.php` the ready-made ones. A note keeps its values under `stats`, by system and field name. In `note_chunks` and `note_links` the secret of such a value is a key for the field (`~…`), not for its group, and `Viewer` asks `Fields::ruler()` which group the field is in now. So a change to a set counts at once without a new index. A hidden group is in `reveals` with a key made from its name (`+…`). A field that is in no group, belongs to another system or is in a set that cannot be read is hidden from players. Renaming a group or field in a ready-made set hides what people have written in it, so do not do that lightly.
- A list may be filtered only on values the viewer can see, or the filter tells what they are. `NoteStore::stats()` takes care of that.
- A hidden note and a missing note give players the same page.
- `src/Notes/Tree.php` places a note at the top level when its parent is hidden, rather than under a visible grandparent.
- Observers see what the whole party knows. Administrators manage accounts, and see the name, world and game master of every campaign, but cannot read campaigns they are not in.
- Every game master and co-game master in a world can read and edit that world's shared notes. Someone who runs one campaign and plays in another in the same world can therefore read them. Put anything private to one campaign in that campaign.
- A world's owner and `world_editors` see everything that belongs to the world, but nothing of its campaigns. `Controller::campaign()` gives pages the same kind of row for a world (`/w/…`) as for a campaign (`/c/…`), with `is_world` set and the id 0, which no campaign has. Build addresses from its `path`, and leave out players and the current date when `is_world` is set.
- A rules library is a row in `worlds` with `is_library`, and is written at `/w/…` with the same pages. Campaigns choose theirs in `campaign_libraries`, which also lists the types that are open to players. They read it at `/c/<campaign>/rules/<library>/…`, where there are no routes that change it. `Controller::campaign()` gives those pages a row with the campaign's id, so its reveals count, and the library's `world_id`. Its `Viewer` sees only that library. The public wiki refuses libraries.
- `ShowsNotes::finder()` decides where a link leads: campaign, world, then libraries. It passes over what the viewer cannot see, so a hidden note never makes a link to a library disappear.
- The opponents of an encounter are for those who see everything. `NoteStore::index()` stores their names under `Secrets::UNKEYED`, which cannot be revealed, so search and "Linked from" leave them out for players.
- A running fight is JSON in `fights`, one row for each campaign. It is not in a file, since it changes with every turn and is thrown away. `version` keeps two game masters from overwriting each other. Players get only what `Fight::order()` returns. Their page asks `/fight/now` every four seconds with a key made from what they see, so a change they may not know about looks like no change.
- `Journal::readable()` decides who reads a journal entry. Every page that shows entries gets them from there. Entries for the writer alone are left out for game masters, also when they see the campaign as that player. A rebuilt index makes an entry private when its file does not say clearly who can read it.
- Comments follow their note: ask `Viewer` about the note first. Links in comments, messages and entries are resolved for the reader, not the writer, and pictures are not shown, since the writer may not be allowed to see them.
- `NewsController` compares what the reader can see now in the note as it is and as it was. If it cannot be sure, it says nothing. Never let it hint at a change or a reveal that the reader cannot find in the note.
- `Todo` has a list for each person (`user_id`) or for the game masters of a campaign (`campaign_id`). `TodoController::shares()` tells who sees the shared one. `templates/todo.php` is on every page, so it must never say anything about the page's address: a hidden page and a missing one are the same.
- A world with `deleted_at` does not exist for anyone. `Controller::campaign()` takes care of that for its pages. A query that lists worlds, campaigns or libraries across the site must leave them out itself. `WorldTrash` restores them, or removes them after 30 days.
- `/print` shows a note through the viewer, like the note's own page, but with no forms.

- What everyone may see is in `public_reveals`. A row counts only while the note still belongs to the campaign, or the world, that made it public, so a note that changes hands is never public by accident. `Reveals::mayPublish()` tells who may decide.
- `WikiController` shows the public wiki (`/wiki/<world>`, and `/c/<campaign>` after it for a section) with its own templates, always through `Viewer::forPublic()`, also for people who are logged in. A wiki that is off gives the same page as one that does not exist. The map, calendar and timeline templates are shared with the app. Never show usernames, members, campaign summaries, real dates or a campaign's current date there. Build links to notes with `note_path()`, since world notes are always in the main part.
- `PlainExport::own()` is what one person wrote and can see. It is the only export with "Only me" entries and messages, so it asks for the signed-in user's own, and refuses while a game master looks as somebody else.
- `ExportController` writes only what the person can open on the site. `PlainExport` with less than everything must match the pages for those readers: it uses the same `Viewer` and the methods of `ShowsNotes`, and `PlainText::clean()` takes out what Markdown keeps in the source but does not show, such as where a link leads, file names of pictures and unused definitions. If a page starts to hide something in the source of a note, hide it there too.

Any new feature that shows note content must filter through `Viewer` and get a leak test in `tests/e2e.py`.

## Random tables

`Tables\Defaults` and `Tables\Names` have the ready-made lists, `TableStore` reads and writes those of a world, `Roller` rolls on them and `Mix` reads how many monsters there are of each kind. Only what a world has changed is a file, so the rest follows new versions. A roll is never stored: the form holds it until it is saved as a note. Results are plain text until then, and are escaped like any other. Players never reach these pages, since tables can hold spoilers.

## Themes

A theme is `assets/themes/<id>.css`, read after `app.css`. It gives other values to the names at the top of `app.css`, and nothing more except fonts and text size. Never write a colour that a theme should be able to change directly in a rule: give it a name. `tests/unit.php` measures the contrast of every pair of text and background. To add a theme, add the file, its name in `Themes::ALL` and a `.swatch-` line in `app.css`. `Themes::for` decides which one a page has. "Page not found" gets the one of the site or the person, so that it does not tell that a world exists.

Themes made on the site are `ThemeStore`'s files in `.themes`. Worlds and campaigns refer to them as `own:<id>`, and `App::theme` falls back to a ready-made one when the file is gone. `ThemeMaker` turns the chosen colours into a value for every name in `app.css`, so a new name there needs one in `ThemeMaker::colours` too; a unit test checks it, and that what is worked out can be read whatever was chosen. Nothing that someone typed is written into a style sheet: only what `ThemeMaker::clean` recognises. `/c/<campaign>/theme/css/<id>` and `/picture/<id>`, and the same for worlds and the wiki, answer only those who may see that place, and players only for a theme in use there. All fonts are in `assets/themes/fonts.css`; a font in a new ready-made theme goes there and in `ThemeMaker::FONTS`.

Theme packages are installed by `ThemePackages` in `data/themes/<id>`, and referred to as `pack:<id>`. `StyleSheet::read` goes through the CSS piece by piece, gives every file a new name made from its content, and refuses anything that could load from another place, or that it cannot read with certainty. If you let it accept more, add to the attacks in `tests/unit.php` first. The files are served to anyone at `/theme/<id>/…`, since the login page can have the theme, so nothing else from a package can be fetched. The page for packages never has a theme. Use `App::hasTheme` to check a theme id, never the lists directly.

## Content packs

`ContentPack` writes and reads a ZIP file with `djevellama-pack.json` (the version of the `format`, `name`, `about`, `author`) and `fields/<set>.yaml`, `tables/<table>.yaml`, `ancestries.yaml`, `templates/<Type folder>.md` and `themes/<theme>.yaml` with its picture. The files look like those in the world's own folders. A file of fields or a table without a `name` holds changes to the ready-made one with that id.

`plan()` reads a pack that someone has uploaded, compares each thing with what the world has, and gives it a function that adds it through the same store as the forms, so the same rules count. Nothing is changed before `run()`. The form sends back `state`, a hash of what the page showed, so nothing is replaced that the person has not seen. Things are found again by name, and fields by the id of their set too. To add a kind of content, give it a line in `KINDS` and a method with the same name.

## The export file

A ZIP file, written by `src/Zip.php` since the zip extension may be missing. `djevellama.json` has the version of the `format`, the `kind` (`world`, `campaign` or `library`), the chosen `parts`, the `world`, its `campaigns` with their members, reveals, comments and current date, the `libraries`, and what is `public`. People are known by username, notes by the id in their file, and times are in UTC. A reveal `to` null is for the whole party.

`world/` has the same folders as `data/worlds/<world>`, including `.fields`, `.tables`, `.templates`, `.themes`, `.history` and `.journals`, and `libraries/<library>/` the same for each library. `covers/` has the pictures of the world, campaigns and libraries. Raise `ExportController::FORMAT` when an older site could no longer read the file correctly.

`SiteImport` reads it. An uploaded file waits in `data/imports` for at most a day, under the id of the user, until they confirm. Treat all of it as written by a stranger: `place()` decides which paths may exist, notes are parsed again, pictures are recognised by content and cleaned, and a reveal without a clear receiver is dropped. All notes get new ids, in `parent`, `game_date` and `same_day` too. If you add another place where a file refers to an id, map it in `content()`. Everything happens in one database transaction, and the new folders are removed if it fails.

## Backups of the whole site

`Backup` writes `data/backups/<time>-<random>.zip`, with `-auto` for scheduled ones: `worlds/`, `pictures/` and `themes/` as they are in `data`, one JSON object per row in `database/<table>.<n>.jsonl`, and `djevellama-backup.json` with the last migration and the number of rows. All worlds are locked while texts and the database are read, so they agree. A new table must be added to `Backup::TABLES`, or to `LEFT_OUT`, and a unit test checks it. `App::backUpLater()` makes the scheduled one after the page is sent.

`Restore` runs in the installer only, and refuses if there are worlds or tables already. It asks for an administrator in the backup, since the installer is open to everyone. Migrations run up to the one in the backup, then the rows are added, and then the newer migrations run. A migration must therefore also work on tables with rows, which it has to anyway. If anything fails, all it made is removed.

## Accounts and email

- `EmailLinks` sends links that work once and are stored only as hashes. Opening one changes nothing, because mail programs open links by themselves; only the button on the page does.
- An address is saved to the account only after it is confirmed. A new password ends every login and every other reset link.
- Links are built from the address saved with the email settings, never from the request, which can be faked.
- The form for forgotten passwords gives the same answer after the same time, whether or not the address has an account. Keep it that way.
- `SignUps` keeps requests for an account in `sign_ups`, apart from `users`, until an administrator approves them. Only the owner of an address is told that it is in use, by email. What a stranger writes is never sent to the address they typed, so the form cannot be used to send spam.
- `Providers` asks Google or Discord who someone is, and `Identities` keeps which of their accounts belong to whom, by the id that never changes. An account is never connected because the email address is the same. The owner connects it with the password, so nobody can take over an account with an address they got hold of elsewhere.
- Someone who only uses Google or Discord has an empty `password_hash`. `Auth::mustConfirm()` then asks for a fresh login instead of the password. Use it before every change to an account.
- Pictures of users are in `data/pictures`, named by a random id that is new for every picture. Only people in a campaign together, and administrators, can open them. Those of campaigns and worlds are kept the same way, and `PictureController::logo` decides who can open them.
- `Auth::allows()` limits how often something can be done in 15 minutes. `Captcha` guards forms that people can send without logging in. Each solution counts once, and only for the visitor who got the challenge.

## People in an import

Those the importer matches with accounts get a row in `offers`, not in `members`, and answer on the front page. Every check of access uses `members`, so they see nothing before that. `Offers::remove()` takes away all that came in their name.

## Boxes

`Boxes` adds `> [!note] Title` to the Markdown parser. Its inline parser marks the start, and when the whole document has been read, the quote becomes a `Box` with a `BoxTitle`. `editor/src/markdown.js` has the same rule for the visual editor. Change both together.

## HTTPS

A page opened over HTTP is sent on to HTTPS, but only to an address that an administrator has used over HTTPS while logged in (`https_hosts` in the settings), or the one in emails. Otherwise a site without HTTPS would become unreachable. With and without `www.` lead to the one that is known, also over HTTPS, since a login on one does not count on the other. A host name instead of `false` chooses which. Forms are never sent on, since what was written would be lost. `'https' => false` in `config/config.php` turns it off, and a restored backup forgets the addresses.

## Code

The project folder is the web root, because simple hosting plans allow nothing outside it. `.htaccess` sends every address except `assets/` to `index.php`, and each private folder also refuses visitors by itself. `src/WebRoot.php` restores these files if an upload leaves them out.

Plain PHP without a framework. `index.php` starts `src/App.php`, which holds the route table. Controllers are in `src/Controllers`, HTML in `templates`. Always print values with `e()`. An id may be made of digits only, and PHP turns such an array key into a number, so write `(string)` before you use a key as an id. JavaScript is optional everywhere.

`editor/` is the source of the visual editor, built on ProseMirror. The result, `assets/editor.js`, is committed, and `assets/app.js` loads it only for those who turn it on. The text box stays in the page and always holds the Markdown that is saved. In `editor/src/markdown.js` every block remembers the lines it came from, and those lines are written back unless the block was changed. A block that would not look the same after being written anew is shown as Markdown instead. Before saving, `Source.text()` checks that everything is still inside the same secrets, and refuses if not. Its rules for links, pictures and secrets must follow `WikiLinks.php`, `ImageEmbeds.php` and `Secrets.php`.

`vendor/` is committed on purpose, so the project can be uploaded without Composer. It holds only league/commonmark, symfony/yaml, altcha-org/altcha and what they need. Database changes go in a new numbered file in `migrations/`; never edit one that has been released.
