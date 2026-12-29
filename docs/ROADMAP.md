# Roadmap

Each milestone ends with something you can use at the table.

1. **Wiki core (done).** Accounts, roles, worlds and campaigns, notes, links, reveals, search, versions, installer.
2. **Images and maps (done).** Pictures in notes, and maps with pins that can be hidden and revealed one by one, and maps inside maps.
3. **Sessions and calendar (done).** Calendars with their own months, weekdays, leap years, festival days and moons, a current date for each campaign, events, sessions, a timeline, and dates converted between calendars.
4. **Editor and pictures (done).** Pictures placed left, right or centred, with text wrapped around them, templates for each entry type that game masters can change, and a visual editor that each person can turn on and off.
5. **Accounts.**
   1. Email addresses, choosing a new password by email, and a bot check on public forms that runs on the site itself (done).
   2. Sign-up without an invite, where an administrator approves each new account. Invites still work and need no approval (done).
   3. Login with Google and Discord, for sites that add their keys (done).
   4. Pictures of users shown in their campaigns. Administrators see the name, world and game master of every campaign, with those they are not part of in another colour (done).
   5. Two-factor login (on hold).
6. **Public wiki.** Notes and secrets can be revealed to anyone, without login. One wiki for each world, with a section for each campaign, linked from the landing page and the campaign overview.
7. **Libraries.** Custom fields per type and game system, rules kept apart from the world and switched on per campaign, encounters built from opponents with counts, a printable view, an initiative tracker, and a generator for random NPCs.
8. **Export and import.** Move DjevelLama content between sites, or export it as plain Markdown. Choose everything, a world, a campaign or a player, and then which parts. For a player, their own things are chosen from the start, and what has been revealed to them can be added. Scheduled backups.
9. **Player side.** Player journals, private notes to the game master, comments, and a "new since last time" list after reveals.
10. **Themes and plugins.** Themes as CSS packages first. Then plugins, installable only by administrators, since PHP plugins can do anything the site can.

Ideas to work out, not yet placed in a milestone:

- **Find missing links.** On a note, list the other notes that mention its title or one of its aliases without linking to it, and let the game master choose which to turn into links. Looks possible: titles, aliases and the text of every note are already in the database. To decide: how to treat short or common names. It must leave existing links, code and picture names alone, and only change notes the person may edit.
- **Generated maps.** Make maps of towns and other places with [watabou's generators](https://watabou.github.io/). No API for other sites' servers was found. The author allows use of the maps, also commercially. Two ways: link to the generators and add the downloaded picture as a map, or build the [older open-source town generator](https://github.com/watabou/TownGeneratorOS) (GPL-3.0, towns only, from 2019) into DjevelLama.

Smaller things: a sidebar that stays fast with thousands of notes, rebuilding the index without stopping at a file that cannot be written or has a badly encoded name, note boxes (`> [!note]`), renaming worlds, archiving campaigns, a graph of links.
