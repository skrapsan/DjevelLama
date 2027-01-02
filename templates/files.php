<section><h2>Templates</h2>
  <p>Choose what a new note of each type starts with. <a href="<?= url("/{$ctx['path']}/templates") ?>">Change templates</a></p></section>
<section><h2>Fields</h2>
  <p>Each game system gives notes fields for statistics. Change them, or make a set for your own system. <a href="<?= url("/{$ctx['path']}/fields") ?>">Change fields</a></p></section>
<section><h2>Content packs</h2>
  <p>Share <?= $ctx['is_library'] ? 'fields and templates' : 'fields, random tables, ancestries, templates and themes' ?> as one file, or add them from a pack that someone has made. <a href="<?= url("/{$ctx['path']}/packs") ?>">Open content packs</a></p></section>
<section><h2>Export</h2>
  <p>Save a copy of this <?= $ctx['is_library'] ? 'library' : ($ctx['is_world'] ? 'world' : 'campaign') ?> as one file, for DjevelLama or as plain Markdown. <a href="<?= url("/{$ctx['path']}/export") ?>">Export</a></p></section>
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/reindex") ?>"><?= csrf() ?>
  <h2>Files on disk</h2>
  <p>If you have added or changed Markdown files over FTP, or edited them in Obsidian, rebuild the index so links and search are up to date. The files for this <?= $ctx['is_library'] ? 'library' : 'world' ?> are in <code>data/worlds/<?= e($ctx['world_slug']) ?></code>.</p>
  <button class="second">Rebuild index</button>
</form>
