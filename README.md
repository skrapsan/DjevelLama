# DjevelLama

A campaign wiki for tabletop game masters, for any game system. Notes are Markdown files with `[[wiki links]]`, and you decide what each player gets to see. It runs on ordinary shared web hosting.

**Status: in development, but in use.** The wiki, themes, accounts, roles, reveals, pictures, maps, calendars, events, sessions, the timeline, the visual editor, public wikis, fields for game systems, rules libraries, encounters, the initiative tracker, player journals, comments, messages, the randomizer, export, import and backups of the whole site work. A theme editor and content packs are still to come: see the [roadmap](docs/ROADMAP.md).

## What works today

- Wiki links with autocomplete, backlinks, a search for places that could be links, tags, properties, search and earlier versions
- A tree of notes, where any note can have child notes, with a switch to browse by type instead
- Entry types, each with its own icon, for knowledge, locations, factions, opponents and NPCs, encounters, items, spells and abilities, maps, calendars, events, and sessions
- Templates for each entry type, with hints that only show in the editor
- Fields for statistics in D&D 5e, Pathfinder 1 and 2, Draw Steel, Shadowdark, Cypher and your own system, hidden from players until you reveal them, and lists that can be sorted and filtered by them
- A visual editor, if you would rather not write Markdown
- Email addresses for accounts, so people can choose a new password when they forget theirs
- Pictures in notes, beside the text or on their own, which players can open only when the text showing them is revealed
- Maps you can zoom and move around, with pins that link to notes
- Your own calendars, with months, weekdays, leap years, festival days and moons, and a current date for each campaign
- Events and sessions on the calendar, over one or several days, or every year
- A timeline of everything with a date, and dates converted between calendars
- Whole notes or single passages can be hidden, then revealed to the party or to chosen players
- Shared worlds: several campaigns can use one world, each with its own reveals and sessions
- Worlds can be written on their own, by their owner and the editors they add
- Encounters with their opponents counted and added up, ready to print
- An initiative tracker that players can follow on their own screens
- Five themes, each light and dark, for the site, a world, a campaign or only for yourself
- A randomizer that makes NPCs and encounters, with lists you can change and random tables of your own
- Journals for players, who choose who can read each entry
- Comments under notes, and a private conversation between each player and the game masters
- A list of what is new to each person since last time
- Rules libraries with spells, items and opponents that campaigns in any world can use
- A public wiki for each world, if you turn it on, with only what you have revealed to everyone
- Export of worlds, campaigns and libraries, as a file for DjevelLama or as plain Markdown, and import of the first kind
- To-do lists beside every page: one of your own, and one that the game masters of a campaign share
- Backups of the whole site, by hand or on a schedule, which can be restored in a new installation
- Four roles per campaign: game master, co-game master, player and observer
- A trash where deleted notes and pictures can be restored or removed for good, and the same for whole worlds
- "See the campaign as" any player, to check what they can read
- Sign-up for people without an invite, if you open it, where an administrator approves each one
- Login with Google and Discord, if you add their keys
- Pictures of the people in a campaign
- Invite links, account administration and a web installer

## Installing on a web host

You need Apache, **PHP 8.5 or 8.6** with `pdo_mysql` and `mbstring`, and one MariaDB database. Composer, Node.js and SSH are not needed.

1. In the hosting control panel, set the PHP version to 8.5 or newer, create an empty database with a user, and turn on HTTPS. DjevelLama sends people on from HTTP to HTTPS by itself, once an administrator has been logged in over HTTPS. If HTTPS ever stops working, add the line `'https' => false,` right after `return array (` in `config/config.php`, and people stay on the address they open. The address with and the one without `www.` lead to the same one: the one in emails, or else the one an administrator used first. To choose yourself, write it there instead of `false`, such as `'https' => 'www.example.com',`.
2. Download this repository as a ZIP file and unpack it.
3. Upload everything to the folder your domain shows, or to a subfolder of it. Some programs hide or skip files whose names start with a dot, such as `.htaccess`. If one is left behind, the site creates it on the first visit to its front page.
4. Open the site in a browser and fill in the installer. Do this right after uploading, because the first visitor to reach the installer sets the administrator password.
5. Check that `https://your-site/data/.gitignore` does **not** show or download a file.

**Upgrading from a version with a `public` folder:** upload the new files, open the site's front page once, and then delete `public` from the server. Old `/public` addresses are sent on to the new ones.

**Upgrading:** back up first, then upload the new files over the old ones. Leave `data/` and `config/` alone. Database changes are applied on the next visit.

**Backup:** you need `data/worlds` (your notes), `data/pictures` (pictures of users) and a database export (accounts, roles and what has been revealed).

## Email

Email is off until an administrator turns it on under **Administration**. Write an address at the site's own domain to send from, such as `noreply@example.com`, and an address that gets a test. Many web hosts must be told which addresses a site may send from, so do that first in your host's control panel. Everything goes through the host's own mail server.

With email on, people can add an address on their account page and confirm it with a link. They can then log in with it, and choose a new password when they forget theirs. If you move the site to another address, save the email settings again, because links in emails lead to the address the site had when you saved.

## Sign-up without an invite

Sign-up is closed until an administrator opens it under **Administration**, and it needs email. People then find **ask for an account** on the login page. They confirm their email address, and can write who they are. Administrators get an email if their own account has an address, and approve or decline each request under **Administration**. Invite links work as before and need no approval.

The forms for forgotten passwords and sign-up have a bot check, [ALTCHA](https://altcha.org/). It gives the visitor's browser a second or two of work instead of a puzzle. It runs on your own site, sets no cookies and contacts nobody else.

## Login with Google and Discord

Follow the [guide](docs/LOGIN.md) to get the keys, and add them under **Administration**. Each button appears when its keys are in place. New people still need an invite or your approval. This needs the PHP extension `curl`, which most web hosts have.

## The visual editor

Turn it on or off with the **Visual editor** button above the text of a note. Your choice is remembered for you alone, on all your devices. Notes are still saved as Markdown, so people who write in different ways can work on the same note.

- Type `[[` to link to a note, or select some words and choose **Link**. Click a link to change it.
- Secrets are boxes with a title. Text cannot slip out of one: only **Stop hiding** removes the box and keeps its text.
- Typing `## `, `- `, `1. `, `> ` or `**bold**` works too, and pasted Markdown is understood.
- Things it cannot show without changing them, such as task lists, code and HTML, are in a dashed box with an **Edit as Markdown** button.
- Parts of the note you do not touch are saved exactly as they were.

## Pictures

In the editor, use **Add image**, paste a picture, or drop one on the text. It is shown by a code such as `![[tavern.jpg]]`; `![[tavern.jpg|300]]` sets the width and `![[tavern.jpg|The tavern at night]]` describes it for people who cannot see it. Add `|left` or `|right` to put it at the side with the text around it, or `|center` to centre it: `![[tavern.jpg|right|300]]`. With the cursor on the picture's code, the buttons **Left**, **Centre** and **Right** do the same. On a phone, pictures get a line of their own. JPG, PNG, GIF and WebP work.

Players can open a picture only when they can read text that shows it, so a picture inside a secret stays secret until you reveal that passage. The page never shows players the file name. Hidden details in photos, such as where they were taken, are removed on upload.

The files are in `images` folders in `data/worlds`. You can also upload pictures there over FTP and choose **Rebuild index**, but then those hidden details are not removed.

## Fields for a game system

Choose a game system under **Members and settings**, and the notes of the campaign get fields for statistics, such as armour class for opponents and price for items. A world can have a main system that new campaigns start with. The notes of a world have fields for the systems of all its campaigns, and each campaign shows its own.

Fields are in groups. An open group is seen by everyone who can see the note. A hidden group is revealed like a secret, in each note, to the whole party or to some players. Statistics of opponents are hidden from the start.

Each list of notes has **Sort and filter**. Players can only use fields they have seen something in, and what is still hidden never counts.

Change the sets, or make your own, under **Change fields**. They hold names of fields only, no rules. All campaigns in the world share them, and a change counts at once in every note. The files are in `data/worlds/<world>/.fields`.

## Tags

The note form suggests standard tags for each type, such as `town` and `inn` for locations. Click one to add or remove it, or write your own. Anyone who can see the note can see its tags, so do not put a secret in them. Each list of notes can be filtered by its tags.

## Templates

A new note starts with the template for its type. Change them under **Members and settings**, **Change templates**. All campaigns in the world share them, and notes you already have stay as they are.

A template can hold hints, such as `1. {{What could draw the players here?}}`. A line with a hint is seen only in the editor, and is not found by search. Replace the hint with your own words and the line shows up. A heading with nothing but hints under it stays out of sight too. This works in every note, so do not write `{{ }}` around something readers should see.

The files are in `data/worlds/<world>/.templates`, one for each type, named like the type's folder.

## Maps

Create a note of the type **Maps** and choose or upload its picture. On the saved map, choose **Edit pins** and click where you want a pin. Click a pin to change it. You can drag a pin to move it at any time, also without choosing **Edit pins**, and undo the move under the map. Without JavaScript, use **Add a pin** and **Change** beside the map.

- A pin that links to a note follows that note: players see the pin once the note is revealed to them. Until then nothing on the page shows that it is there.
- A pin with only a label is seen by everyone who can see the map.
- To hide any pin, choose **Only those I choose** in its form. Tick nobody to keep it hidden, and reveal it later under **On this map**, to the party or to single players. A linked note must be revealed too. In a map shared by several campaigns, the pin is then hidden in all of them, and each campaign reveals it separately.
- A pin can link to another map. The smaller map then has a **Zoom out to** link back to that place on the larger one. Other pinned notes have **Show on map**. Players get these links only when they can see the pin.

For game masters, the pins show who can see them: red for nobody, brown for some players, green for the whole party and blue for everyone. Notes and secrets use the same colours, each with its own pattern. The pins are stored as `pins` in the map's file. Earlier versions of a note bring back its text, not its pins.

## Calendars

Create a note of the type **Calendars**, and start from our own calendar, from 12 months of 30 days, or from an empty one. **Change months, weekdays and moons** opens the setup.

- **Festival days** are listed among the months, where they fall in the year, but have no weekday. One that only happens in leap years has 0 days, and 1 in leap years.
- **Moons** need the number of days between full moons, such as 29.53, and one day with a full moon. The month view marks full, new and half moons.
- **The current date** belongs to one campaign, also when several share the calendar. Open a day and choose **Make this the current date**. Move it from the calendar or the campaign's front page.

Players see the calendar and the current date once you reveal the calendar's note. If you move or rename a month, the current date follows it. If you remove the month, you are asked to set the date again.

The rules are stored as `calendar` in the note's file, and the current date in the database. Earlier versions of a note bring back its text, not its calendar.

## Events and sessions

Any note can have a date in the game world. Open **Date** in the editor and write the first day, and a last day if it lasts longer. **Repeats every year** suits festivals and birthdays. To add an event straight from the calendar, open a day and choose **Add an event on this day**, or press **+** on the day.

A **session** starts on the campaign's current date, and also has the date you played. Tick the box under the date to move the current date to the session's last day when you save.

The calendar shows a note on all its days. Players see it there only when the note is revealed to them, and see dates only when the calendar is revealed too. Moving the current date never reveals anything. For game masters, a dashed outline marks notes that nobody else can see.

Switch between **Month**, **Week** and **Day** above the calendar. The world's notes have one colour and the campaign's another. Choose either name to see only those. Dates have no time of day, so a day lists its events without hours.

When you change a calendar, dates follow their months. If a day or month is removed, the calendar lists the notes whose dates no longer exist.

## Timeline and several calendars

**Timeline** in the sidebar lists every note with a date, in order. Choose a type or a tag to see less. Players see only what is revealed to them.

A world can have several calendars. Open one and choose **Link to another calendar**, and then write one day as it is called in both. From then on, dates are shown in both calendars, and the month view and the timeline include the events of both. With three or more, link each one to any of the others.

Players see a converted date only when both calendars are revealed to them. The campaign's front page keeps to one calendar. To change which, open the other one and choose **Use this calendar for the campaign**.

The link is stored as `same_day` in the file of the calendar you started from. A note's date is stored as `game_date` in its file: the calendar's `id`, and `start` and `end` as year, month number and day. The real date of a session is `played`.

## Arranging notes

Choose a **Parent note** in the editor, or use **Add a child note** on the note itself. You can also drag notes in the sidebar tree: drop on a note to put it inside, or on the line between two notes to choose the order. On a touch screen, drag by the dots at the right. With a keyboard, use the arrow keys on the dots. Notes you have not placed are sorted by title, after those you have.

The file's properties store the place as `parent`, the other note's `id`, and `order`. The sidebar switch between **Tree** and **By type** is remembered for each user.

A revealed note under a hidden one appears at the top level for players, so the hidden parent stays secret. Reveals do not carry over from parent to child.

## Encounters

In the editor, an encounter has rows for its opponents: how many, and the title of a note. It is found like a link, so it can also be in the world or in a rules library. The encounter then lists its opponents and adds up fields such as XP and hit points for all of them. An opponent without a number in a field is counted as missing below the total. Only game masters see the list and the totals, also when the encounter is revealed.

To choose which fields are added up, open **Fields**, the game system, and **Totals in encounters**. A total uses the first number in the field, so "7 (2d6)" counts as 7. DjevelLama does not work out how hard an encounter is.

**Print** on a note opens it on a plain page for paper, with what you can read yourself. An encounter is followed by each of its opponents. For something to hand to players, first choose **See the campaign as**.

The rows are stored as `opponents` in the file, each with `note` and `count`. What is added up is `totals` in the file of the set of fields.

## Initiative

Open an encounter and choose **Set up the fight**, or choose **Initiative** in the sidebar to start with only the player characters. Write the initiative of each one, or let DjevelLama roll a d20 for the opponents, and choose **Begin round 1**. Then **Next turn** goes through the order and counts the rounds.

- **Health** comes from the opponent's fields: Hit Points, HP, Stamina or Health. Write `-7` to take away 7, or `+5` to add 5.
- **Rolls** add the number in the opponent's Initiative, Init or Perception field. Opponents of the same kind share one roll.
- **Games without initiative numbers:** arrange everyone with the arrows instead.
- **Out** passes over someone who has fallen or fled, and leaves them out of the players' list.

Players see **Initiative** in their sidebar once the first round begins. Their page follows along by itself and shows only the order, the round and whose turn it is. An opponent is "Unknown" until its note is revealed to that player. For each one, you can also let players see the name you wrote, or nothing at all. When someone they see nothing of has the turn, their marker stays where it was. Health, conditions and initiative numbers are never sent to them.

A campaign has one fight at a time. It is kept in the database, not in your notes, and is gone when you end it.

## Randomizer

Choose **Randomizer** in the sidebar of a campaign or a world. Only game masters and those who edit the world see it.

- **Random NPC** makes a person with a name that suits their ancestry and gender, a manner, a past, something they want, and perhaps a connection to one of the players in the campaign. Roll any part again, or write over it. **Save as a note** makes an opponent with the tag `npc`. It is hidden, and its manner, background, wishes and the rest are separate secrets, so you can reveal one at a time.
- **Random encounter** makes a goal, the terrain, and a mix of monsters that follows the number of players. The monsters are your own opponents, from the campaign, the world and its rules libraries, with the statistics you have filled in. Narrow them down with a tag or a level. Where nothing suits, there is an empty place to fill. **Save as a note** makes an encounter you can print or start in Initiative.
- **Your own tables** can be about anything, and can be rolled up to 20 times at once.

Give opponents the tag `solo`, `elite`, `standard` or `minion` to say what kind they are. In Draw Steel, the field Organization does the same. An opponent without a kind counts as standard if it has statistics, unless it has the tag `npc`.

All the lists can be changed under **Lists behind the tools**, and belong to the world, so its campaigns share them. A new world asks if you want to look at them first. The ready-made ancestries follow the main game system of the world. Write one result on each line:

| Write | To get |
| --- | --- |
| `Low *6` | a line that comes up six times as often |
| `{2d6+1}` or `{3-12}` | dice, or a number between two others |
| `{Profession}` | a roll on the table with that name, also your own |
| `{Name}` or `{Name: Elf}` | a name |
| `{player}` | one of the players in the campaign |

A mix of monsters is written like `Elite and guards = 1 elite, players-2 standard`, where `players` is the number of players. Halves are rounded up.

## Journals, comments and messages

**Journal** in the sidebar is for everyone in the campaign. The writer chooses who can read each entry: only me, me and the game masters, or everyone in the campaign. DjevelLama never shows an entry for only the writer to anyone else, game masters and administrators included. Entries are Markdown files, though, so whoever runs the web server can open them there, and a [backup](#backups) of the whole site holds them too. Entries can link to notes, but not show pictures. A deleted entry is gone at once, since game masters can open the trash.

**Comments** are at the bottom of every note. Everyone in the campaign who can read the note can read and write them, also people it is revealed to later. So take care with comments on a hidden note: players see them all when you reveal it. Game masters can delete any comment. Comments belong to one campaign, and are never in the public wiki.

**Messages** is a private conversation between one player and the game masters. Every game master and co-game master in the campaign can read it and answer. The number of new messages is in the sidebar.

Links in all three look like plain text to readers who cannot see the note they lead to.

**New since last time** is on the front page of the campaign. Players see notes and passages revealed to them, notes they know whose visible text has changed, and comments and journal entries by others. Changes in parts that are hidden from them are never mentioned. Game masters see only comments and journal entries. The list stays until you choose **Mark all as read**.

## Rules libraries

A rules library holds spells, items, opponents and other rules apart from any world, so you write them once and use them in all your campaigns. Make one with **New library** on the front page. Its entries are written like notes, with the fields of the game system you choose for the library. DjevelLama comes without any rules text.

The game master chooses libraries under **Members and settings**, **Choose libraries**, and ticks the types that players can read at once, such as spells. Everything else is hidden until it is revealed, one entry at a time and for each campaign on its own. Secrets and hidden groups of fields stay hidden also in entries that are open.

- **Links** look for a name in the campaign first, then in its world, and then in its libraries. In the world's own pages and the public wiki, links do not look in libraries.
- **To change an entry for your own game**, open it in the campaign and choose **Copy it to change it**. Links then lead to your copy. Players keep seeing the library's entry, if they could before, until you reveal the copy to them.
- **Who can use it:** the owner and the editors, until the owner shares it with every game master on the site under **Editors and settings**. The game masters of a campaign that uses it can read all of it, secrets included.

- **To put a note of your own in a library,** open it in the campaign or the world and choose **Copy it to a library**. Its pictures and secrets come along, and game masters who use the library can read the secrets. The original stays as it is. Sessions, events and calendars cannot be copied.

A library is never part of a public wiki. Its files are in `data/worlds/<library>`, like those of a world.

## Worlds on their own

Open a world under **Your worlds** on the front page, or from its name above the sidebar in a campaign. You can also start with a **New world** and add campaigns later. A world has the same notes, pictures, maps, calendars and trash as a campaign, but shows only what belongs to the world itself. New notes there are hidden from players until a game master reveals them in a campaign.

The owner is whoever created the world. Under **Editors and settings**, the owner can rename it and add other users as editors. Editors can read and change all notes of the world, secrets included, but not notes that belong to a campaign they are not in.

**To delete a world or a library,** the owner chooses **Delete** at the bottom of **Editors and settings**. The page shows what goes with it, such as campaigns that others run, and asks for the name. It then disappears for everyone at once. The owner can restore it from **Deleted worlds and libraries** on the front page for 30 days, or remove it for good before that. After 30 days it is removed with all its files. This happens when somebody opens the front page.

**When a campaign is over,** its game master can choose **Archive campaign** under **Members and settings**. It then moves to **Archived campaigns** on the front page of everyone in it. Everything in it works as before, and it can be brought back.

## Boxes

A box makes rules, warnings and text to read aloud stand out. Write it as in Obsidian, or choose **Box** in the visual editor:

```
> [!read-aloud] The gate
> Two stone wolves watch you come closer.
```

- The kinds with a look of their own are `note`, `read-aloud`, `rules` and `warning`. Names that Obsidian knows, such as `tip`, `quote` and `danger`, use the one that fits best.
- Without a title, the box is called what its kind is called.
- `[!rules]-` makes a box that is folded until someone opens it, and `[!rules]+` one that can be folded.
- **A box hides nothing.** Use a secret for what players should not see.

## To-do lists

**To do** at the right edge of every page opens beside the page, and stays open until you hide it. On small screens it is in the corner, and opens over the page.

- **Only for you** is the same list everywhere on the site. Nobody else can see it there, but a backup of the whole site includes it.
- In a campaign you run, the list above it is shared by its game masters and co-game masters. Players and observers never see it. It can be part of an export for DjevelLama.

Choose **Change** beside something to write it anew, move it up or down, or remove it. You can also drag it by the dots.

Tick what is done. It stays at the bottom of the list until you choose **Remove what is done**.

## Pictures of campaigns and worlds

A campaign's game master and a world's owner can add a logo or picture under **Members and settings** or **Editors and settings**. It is shown on the cards on the front page and above the sidebar. Members can see it. Others can see the picture of a world while its wiki is on, and of a campaign once it has something in that wiki.

## Themes

DjevelLama has five looks: its own, Old school blue, Old manuscript, Starship and High contrast. Each has a light and a dark version, and follows the setting of your device.

- **The site:** an administrator chooses under **Administration**. This is also the look before someone logs in.
- **A world:** the owner chooses under **Editors and settings**. Its public wiki and its campaigns follow.
- **A campaign:** the game master chooses under **Members and settings**, if it should differ from its world.
- **Only for you:** choose a theme under your account to see that one everywhere, whatever others have chosen.

You see a theme as soon as you click it, and it is kept when you save.

Game masters, co-game masters and those who edit a world can also make their own, with **New theme** on the same settings page:

- Choose seven colours for light and for dark, or start from a ready-made theme. The rest is worked out from them, so that buttons, the sidebar and what is hidden or revealed can always be read.
- Choose fonts for headings, for notes and for menus, and larger text if you like.
- Add a background picture, once or as a pattern, and choose how strong it is.
- A sample shows the theme while you work, and you are told if text, headings or links become hard to read.

A theme belongs to the world, and all its campaigns can use it. It comes along in an export.

Administrators can install theme packages: ZIP files with CSS, fonts and pictures, which can change more than the editor can. Everyone on the site can then choose them. A package cannot run code or load anything from other sites. [Making a theme package](docs/THEMES.md) explains how, and the ready-made themes can be downloaded to begin from. If a theme makes a page impossible to use, add `?theme=none` to its address.

## Content packs

A content pack is one file with what you have made for a world: fields for a game system, random tables, ancestries, note templates and themes. Use it in your other worlds, or share it with others. Open **Content packs** from the settings of a campaign, a world or a rules library.

- **Make a pack:** choose what to put in it. It has no notes and nothing about your players, but look through tables and templates for secrets first.
- **Add from a pack:** first you see what is in it, and choose what to add. What you have made or changed yourself is kept, unless you choose to replace it or to add the new one beside it.
- If a pack would show players a field that is hidden now, the page says which one, and leaves the change out unless you choose it.

## The public wiki

Each world can have a wiki that anyone can read without logging in. It is off until the world's owner or an editor turns it on under **Editors and settings**. It is then linked from the login page, the front page and the world's campaigns, and listed at `/wiki` with all other public worlds. Search engines are asked to leave it out, but anyone with the address can open it.

The wiki shows only what is revealed to **Everyone**, a choice of its own beside the whole party and single players. Notes and secrets are chosen one by one, and a picture follows the text that shows it.

- **World notes** are in the main part of the wiki. Only the world's owner and editors can reveal them to everyone, and players then see them in all campaigns of the world.
- **Notes of a campaign** are in the campaign's own section, which appears once something in it is public. The campaign's game masters choose, and its players see them too.

**Maps** show their open pins, except those that lead to a note that is not public. A hidden pin can be revealed to everyone like anything else. **Calendars** show public notes with a date once the calendar itself is public, and so does the **timeline**. A campaign's timeline has the world's public events and its own. The current date of a campaign is not shown.

**Everyone** includes your players at once, also while the wiki is off. Before you turn it on, choose **See how it would look**. The wiki never shows usernames, members or when you played.

## Export

Choose **Export** in the settings of a campaign, a world or a rules library. Game masters and co-game masters can export their campaign, and a world's owner and editors the world. You choose the parts, and get a ZIP file with nothing in it that you cannot read on the site. A world comes with only the campaigns you run.

- **For DjevelLama:** the files as they are, with reveals, journal entries and comments. Keep it as a copy, or import it here or on another site.
- **Plain Markdown, everything:** for other programs, such as Obsidian. Hidden parts are in boxes that say so, and each note tells who can see it. Do not give this one to players.
- **Plain Markdown, only what the whole party knows:** safe to give to players. For a world, the choice is instead what is revealed to everyone.

Journal entries for "Only me", messages, a running fight and the trash are never in these files.

**What is yours:** everyone in a campaign can choose **Export your own entries** under Journal, and get what they wrote as plain Markdown: journal entries, also those for "Only me", comments, and a player's messages with the game masters. Players and observers can add what they know: notes, sessions, pictures, comments, shared journal entries and what they can read in the rules libraries.

## Import

Choose **Import** on the front page, and a file exported for DjevelLama. You first see what is in it, and can cancel. It always becomes a new world or library that you own, and changes nothing that was there.

- Write the username each person has on this site. They are asked on their front page, and become members when they say yes. They keep what was revealed to them, their comments and their journal entries. If they say no, their comments and journal entries are removed from the copy. Anyone you leave empty is left out. You become the game master, and a former game master a co-game master.
- A rules library can be imported too, or you can use one that is already on the site.
- The public wiki of the new world is off.

The largest file is set by `upload_max_filesize` and `post_max_size` in PHP. If yours is too large, export without pictures or earlier versions.

## Backups

Administrators find **Backups** at the top of **Administration**. One holds the whole site: worlds, campaigns, pictures, accounts and settings. **It also holds text that administrators cannot read on the site**, such as journal entries for "Only me", messages and private to-do lists, and the pages where people write those say so. Keep the files private. You need your password to download one.

- **Schedule:** every day, week or month, and how many to keep. No cron job is needed. It is made right after somebody opens a page, and administrators see on the front page if it failed.
- Backups are kept in `data/backups` on the same server. Download one now and then, so you have it if the server is lost.
- Changes cannot be saved for the moment it takes to read the texts. Reading works all the time.

**To restore one** in a new installation:

1. Upload DjevelLama as for a new site, in the same version as the backup or a newer one, and create an empty database.
2. Open the site and choose **Restore a backup** in the installer. Upload the file, or put it in `data/backups` with FTP first if it is too large.
3. Write the username and password of an administrator in the backup. The password is the one from when the backup was made. An administrator who only logs in with Google or Discord cannot do this, so set a password on one account.
4. If the address is new, check email and login with Google and Discord under **Administration**.

**If the site itself is broken,** do the same in its own folder. First download the backup. Then move `data/worlds`, `data/pictures` and `config/config.php` to another place, without deleting them, and use an empty database or another table prefix. Do it in one go, since the installer is open to anyone until you are done.

## Hiding things

Notes start hidden. Inside a note, hide a passage like this:

```markdown
The innkeeper greets you warmly.

:::secret The innkeeper's past
She used to serve the [[Cult of Hel]].
:::
```

When you save, each secret gets a short code such as `{#k3f9ab}`. Leave it in place: it is how reveals follow the passage when you edit it.

Players never receive hidden text. It is also left out of their search results and backlinks, and a link to a hidden note looks like plain text. Titles, tags and properties are visible to anyone who can see the note.

## Development

```bash
docker compose up --build
```

Then open <http://localhost:8080>, with `db` as the database host and `djevellama` as database name, user and password. The `data` and `config` folders must be writable by the web server. Tests:

```bash
php tests/unit.php
```

```bash
python3 tests/e2e.py http://localhost:8080 db data/mail
```

The second one needs a fresh site that has not been installed yet. The test server sends no email, but keeps it as files in `data/mail`. The tests also play the part of Google and Discord, on port 9000 of your computer.

`assets/editor.js` is built from the `editor` folder. Running DjevelLama never needs Node.js, but changing the visual editor does:

```bash
cd editor && npm ci && npm test && npm run build
```
 How it all fits together is described in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Licence

DjevelLama is free software under the [GNU AGPL, version 3 or later](LICENSE). If you host a changed version for others, you must offer them its source. The licence does not cover the notes you write. Libraries in `vendor/`, those built into the visual editor ([list](editor/LICENSES.txt)), the bot check in `assets/altcha-3.9.2`, and the Alegreya fonts (SIL Open Font License) keep their own licences.
