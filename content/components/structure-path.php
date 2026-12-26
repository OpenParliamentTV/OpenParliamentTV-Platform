<?php defined('OPTV') or die(); ?>
<?php
/**
 * The way up from an electoral period, a session or an agenda item.
 *
 * A level that has a page of its own is a link and carries its type icon; the icon, not an underline, says it can be opened. A level without a page (the parliament, the number of an agenda item) is plain text.
 *
 * @var array $structurePath The levels, outermost first, each [ 'label' => …, 'type' => … | null, 'href' => … | null ].
 */

require_once(__DIR__ . '/../../modules/utilities/security.php');

$structurePathIcons = [
	'electoralPeriod' => 'icon-type-electoral-period',
	'session' => 'icon-type-session',
	'agendaItem' => 'icon-type-agenda-item',
];
?>
<nav class="structurePath">
<?php foreach (($structurePath ?? []) as $structurePathIndex => $structurePathLevel): ?>
	<?php if ($structurePathIndex > 0): ?><span class="structurePathSeparator" aria-hidden="true">›</span><?php endif; ?>
	<?php if (!empty($structurePathLevel['href'])): ?>
	<a href="<?= hAttr($structurePathLevel['href']) ?>"><?php if (isset($structurePathIcons[$structurePathLevel['type'] ?? ''])): ?><span class="<?= hAttr($structurePathIcons[$structurePathLevel['type']]) ?>" aria-hidden="true"></span><?php endif; ?><?= h($structurePathLevel['label']) ?></a>
	<?php else: ?>
	<span><?= h($structurePathLevel['label']) ?></span>
	<?php endif; ?>
<?php endforeach; ?>
</nav>
