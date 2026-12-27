# Roadmap

Each milestone ends with something you can use at the table.

1. **Wiki core (done).** Accounts, roles, worlds and campaigns, notes, links, reveals, search, versions, installer.
2. **Images and maps (done).** Pictures in notes, and maps with pins that can be hidden and revealed one by one, and maps inside maps.
3. **Sessions and calendar (done).** Calendars with their own months, weekdays, leap years, festival days and moons, a current date for each campaign, events, sessions, a timeline, and dates converted between calendars.
4. **Editor and pictures.**
   1. Pictures placed left, right or centred, with text wrapped around them, and templates for each entry type that game masters can change (done).
   2. A visual editor that each person can turn on and off. The files stay Markdown, and links, secrets and pictures must survive a round trip unchanged.
5. **Accounts.** Sign-up without an invite, where an administrator approves each new account. Invites still work and need no approval. Email addresses, password reset, login with Google and Discord, Cloudflare Turnstile on public forms (optional, off until keys are added), pictures of users shown in their campaigns, and two-factor login. Administrators see every campaign, with those they are not part of in another colour.
6. **Public wiki.** Notes and secrets can be revealed to anyone, without login. One wiki for each world, with a section for each campaign, linked from the landing page and the campaign overview.
7. **Libraries.** Custom fields per type and game system, rules kept apart from the world and switched on per campaign, encounters built from opponents with counts, a printable view, an initiative tracker, and a generator for random NPCs.
8. **Export and import.** Move DjevelLama content between sites, or export it as plain Markdown. Choose everything, a world, a campaign or a player, and then which parts. For a player, their own things are chosen from the start, and what has been revealed to them can be added. Scheduled backups.
9. **Player side.** Player journals, private notes to the game master, comments, and a "new since last time" list after reveals.
10. **Themes and plugins.** Themes as CSS packages first. Then plugins, installable only by administrators, since PHP plugins can do anything the site can.

Smaller things: a sidebar that stays fast with thousands of notes, rebuilding the index without stopping at a file that cannot be written or has a badly encoded name, note boxes (`> [!note]`), renaming worlds, archiving campaigns, restoring from the trash in the browser, a graph of links.
