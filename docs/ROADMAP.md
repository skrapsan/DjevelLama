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
   1. Done: fields for each type of entry, such as armour class for opponents, with a game system for each campaign, ready-made and own sets, groups that are open or hidden until revealed, and lists that can be sorted and filtered.
   2. Done: rules libraries, with spells, items, opponents and other rules kept apart from any world. They have an owner and editors, and can be shared with every game master on the site. A campaign chooses the ones it uses, and what players can read in them.
   3. Done: encounters built from opponents with counts, also from libraries, with totals of the fields each game system adds up, and a printable view of notes and encounters.
   4. Done: an initiative tracker started from an encounter: turn order, rounds, health and conditions. Players can follow the order on their own screens, where names not revealed to them are "Unknown" and health is never sent.
   5. Done: a randomizer that makes NPCs and encounters, with lists each world can change and random tables of its own.
8. **Export and import.** Two kinds of ZIP file: one for DjevelLama, which another site can import, and one with plain Markdown, for reading in other programs.
   1. Done: export of a world, a rules library or a campaign, for those who can edit it. Choose which parts: notes, pictures, sessions, reveals, journal entries, comments, earlier versions. Nobody gets anything they cannot already read, so a world is exported only with the campaigns they run. Entries for "Only me" are never in it. Plain Markdown can be with hidden parts, clearly marked, or with only what the whole party knows.
   2. Done: import of a DjevelLama file, always as a new world that changes nothing on the site. First a page shows what is in the file. Players are matched to accounts by hand, or left out. The public wiki is off afterwards.
   3. Done: export for a player, and for the others in a campaign. Their own journal, comments and messages are chosen from the start, and what has been revealed to them can be added.
   4. Done: backup of the whole site, for administrators, with a schedule and a number to keep, and restoring one into a new installation. It holds everything, "Only me" entries and messages too, and the pages where people write those will say so.
9. **Player side.** Done: player journals, private conversations with the game masters, comments under notes, and a "new since last time" list.
10. **Themes and content packs.** No plugins with PHP code: a pack or a theme never runs code on the site.
   1. Done: themes: today's look and four more, each light and dark: old school blue (`#18769D`), old manuscript, starship and high contrast. An administrator chooses for the site, and a world or a campaign can have its own, also in its public wiki. Everyone can turn off the themes of others in their account.
   2. Done: a theme editor for game masters: colours, fonts from a list and a background picture, with a preview and a warning when text gets hard to read.
   3. Done: theme packages (ZIP) with CSS, fonts and pictures, installed only by administrators. A package cannot load anything from other sites, since CSS can be used to spy on what people see.
   4. Done: content packs: fields for a game system, random tables, ancestries, note templates and a theme in one file, to share between worlds and sites. Importing shows what is in it first, and never overwrites anything without asking.

Done since: deleting a whole world or library, with 30 days to restore it, to-do lists beside every page where things can be changed and moved, sending people on from HTTP to HTTPS and to one address, asking people before an import adds them to a campaign, rebuilding the index past files that cannot be read or written, archiving campaigns, boxes (`> [!note]`), and copying notes into a library.

Smaller things: a sidebar that stays fast with thousands of notes, a graph of links. Finding places in other notes that could link to a note is done.
