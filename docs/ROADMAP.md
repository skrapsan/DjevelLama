# Roadmap

Each milestone ends with something you can use at the table.

1. **Wiki core (done).** Accounts, roles, worlds and campaigns, notes, links, reveals, search, versions, installer.
2. **Images and maps (done).** Pictures in notes, and maps with pins that can be hidden and revealed one by one, and maps inside maps. The form for maps links to a site where you can make some.
3. **Sessions and calendar (done).** Calendars with their own months, weekdays, leap years, festival days and moons, a current date for each campaign, events, sessions, a timeline, and dates converted between calendars.
4. **Editor and pictures (done).** Pictures placed left, right or centred, with text wrapped around them, templates for each entry type that game masters can change, and a visual editor that each person can turn on and off.
5. **Accounts.**
   1. Email addresses, choosing a new password by email, and a bot check on public forms that runs on the site itself (done).
   2. Sign-up without an invite, where an administrator approves each new account. Invites still work and need no approval (done).
   3. Login with Google and Discord, for sites that add their keys (done).
   4. Pictures of users shown in their campaigns. Administrators see the name, world and game master of every campaign, with those they are not part of in another colour (done).
   5. Two-factor login (on hold).
6. **Public wiki.** One read-only wiki for each world, open without login. Off until the world's owner or an editor turns it on, and search engines are asked not to list it.
   1. Done: worlds on their own, with a page for each world where its owner, and editors they add, write world notes without going through a campaign.
   2. Done: the wiki, with "everyone" as a choice of its own when revealing notes and secrets, never included in "the whole party". World notes are in the main part, and only the world's owner and editors can make them public. Notes of a campaign are in its own section, and its game masters choose. Players also see public world notes in all campaigns of the world. With pictures, search, and links from the landing page and the campaign overview.
   3. Done: maps with their open pins, calendars and timelines in the wiki.
7. **Libraries.** Game rules and statistics.
   1. Fields for each type of entry, such as armour class for opponents. A campaign chooses its game system. Ready-made sets, with field names only and no rules text: D&D 5e, Pathfinder 1, Pathfinder 2, Draw Steel, Shadowdark, Cypher/Numenera, and a general one. A world can change them or make its own. Fields are in groups, and a group is either open with the note or hidden until it is revealed, like a secret. A world note can hold statistics for several systems, since campaigns in one world may play different games. Lists can be sorted and filtered by field. Free properties stay as they are.
   2. Rules libraries: spells, items, opponents and other rules kept apart from any world, with an owner and editors. A campaign switches on the ones it uses, and its game master chooses for each type whether players can read it at once or only when it is revealed. Links look in the campaign first, then the world, then the libraries. An entry can be copied to the world to be changed there. Libraries are never part of a public wiki.
   3. Encounters built from opponents with counts, with totals of the fields that can be added up, and a printable view of notes and encounters.
   4. An initiative tracker started from an encounter: turn order, rounds, health and conditions. Players can follow the order on their own screens, where names not revealed to them are "Unknown" and health is never sent.
   5. Random tables, and a generator that makes NPCs from them and saves the ones worth keeping.
8. **Export and import.** Move DjevelLama content between sites, or export it as plain Markdown. Choose everything, a world, a campaign or a player, and then which parts. For a player, their own things are chosen from the start, and what has been revealed to them can be added. Scheduled backups.
9. **Player side.** Player journals, private notes to the game master, comments, and a "new since last time" list after reveals.
10. **Themes and plugins.** Themes as CSS packages first. Then plugins, installable only by administrators, since PHP plugins can do anything the site can.

Smaller things: a sidebar that stays fast with thousands of notes, rebuilding the index without stopping at a file that cannot be written or has a badly encoded name, note boxes (`> [!note]`), archiving campaigns, a graph of links. Finding places in other notes that could link to a note is done.
