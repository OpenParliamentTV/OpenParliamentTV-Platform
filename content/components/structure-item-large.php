<?php defined('OPTV') or die(); ?>
<?php
/**
 * An electoral period, a session or an agenda item in its large form.
 *
 * Where the compact card (structure-item.php) names an item, this one also says what it holds: a session shows its agenda, an agenda item its speakers, an electoral period the number of its sessions. It is what the lists of the structural pages are made of.
 *
 * @var array $structureItem         A structure node (modules/entities/structure.php).
 * @var array $structureItemOptions  All optional:
 *      path      array  The levels above the item, for content/components/structure-path.php. Left out where the page already says where the item belongs.
 *      showDate  bool   Print the day (default true; a list that lies within one day opts out).
 */

require_once(__DIR__ . '/../../modules/utilities/security.php');
require_once(__DIR__ . '/../../modules/utilities/structure-labels.php');
require_once(__DIR__ . '/../../modules/utilities/entities.php'); // translateContextValue()

$structureNode = $structureItem ?? [];
$structureOptions = $structureItemOptions ?? [];
$structureType = $structureNode['type'] ?? '';
$structureHref = $structureNode['href'] ?? '';

$structureKicker = '';
if ($structureType === 'electoralPeriod') {
	$structureKicker = $structureNode['parliamentLabel'] ?? '';
} elseif ($structureType === 'agendaItem' && ($structureNode['officialTitle'] ?? '') !== ($structureNode['title'] ?? '')) {
	$structureKicker = $structureNode['officialTitle'] ?? '';
}

$structureDate = (($structureOptions['showDate'] ?? true) || $structureType === 'electoralPeriod') ? optvStructureDateLabel($structureNode) : '';
$structureTime = optvStructureTimeLabel($structureNode);

// The count of an electoral period's sessions, with the icon of what is counted.
$structureStats = [];
if (isset($structureNode['sessionCount'])) {
	$structureStats[] = ['icon' => 'icon-type-session', 'count' => $structureNode['sessionCount'], 'label' => ($structureNode['sessionCount'] == 1) ? L::session() : L::sessions()];
}
?>
<div class="structureItem" data-type="<?= hAttr($structureType) ?>" data-structure-id="<?= hAttr($structureNode['id'] ?? '') ?>">
	<div class="thumbnailContainer">
		<div class="rounded-circle"><span class="typeIcon" data-type="<?= hAttr($structureType) ?>"></span></div>
	</div>
	<div class="structureBody">
		<?php
		if (!empty($structureOptions['path'])) {
			$structurePath = $structureOptions['path'];
			include(__DIR__ . '/structure-path.php');
		}
		?>
		<?php if ($structureKicker !== ''): ?>
		<div class="structureKicker"><?= h($structureKicker) ?></div>
		<?php endif; ?>
		<?php // The link of the name covers the whole item (.stretched-link), so a click anywhere on it opens the item, as on the compact card. ?>
		<h3 class="structureTitle"><a class="stretched-link" href="<?= hAttr($structureHref) ?>"><?= h(optvStructureLabel($structureNode)) ?></a></h3>
		<?php if ($structureDate !== '' || $structureTime !== ''): ?>
		<div class="structureWhen"><?php
			if ($structureDate !== '') {
				echo '<span>'.h($structureDate).'</span>';
			}
			if ($structureTime !== '') {
				echo '<span class="structureTime"><span class="icon-clock-1" aria-hidden="true"></span>'.h($structureTime).'</span>';
			}
		?></div>
		<?php endif; ?>
		<?php if (!empty($structureNode['agendaTitles'])): ?>
		<div class="structureContents"><span class="icon-type-agenda-item" aria-hidden="true"></span><?php
			// The separator stays with the title before it, so that no line begins with one.
			foreach (array_values($structureNode['agendaTitles']) as $structureIndex => $structureAgendaTitle) {
				echo ($structureIndex > 0 ? '&nbsp;· ' : '').'<span>'.h($structureAgendaTitle).'</span>';
			}
		?></div>
		<?php elseif (!empty($structureNode['speakers'])): ?>
		<div class="structureContents"><span class="icon-type-person" aria-hidden="true"></span><?php
			foreach (array_values($structureNode['speakers']) as $structureIndex => $structureSpeaker) {
				echo ($structureIndex > 0 ? '&nbsp;· ' : '').'<span class="structureSpeaker">'.h($structureSpeaker['label']);
				// Whoever chairs the sitting carries the sign the speech cards give the chair (.resultChair), with the office as its title.
				if (!empty($structureSpeaker['chair'])) {
					$structureChairLabel = (string)translateContextValue($structureSpeaker['chair']);
					echo ' <span class="structureChair icon-graduation-cap" role="img" title="'.hAttr($structureChairLabel).'" aria-label="'.hAttr($structureChairLabel).'"></span>';
				}
				if (!empty($structureSpeaker['faction']['id'])) {
					echo ' <span class="partyIndicator partyIndicatorInline" data-faction="'.hAttr($structureSpeaker['faction']['id']).'">'.h($structureSpeaker['faction']['label']).'</span>';
				}
				echo '</span>';
			}
		?></div>
		<?php endif; ?>
	</div>
	<?php if (!empty($structureStats)): ?>
	<div class="structureStats">
		<?php foreach ($structureStats as $structureStat): ?>
		<div class="structureStat">
			<span class="<?= hAttr($structureStat['icon']) ?>" aria-hidden="true"></span>
			<div><b><?= h(number_format($structureStat['count'])) ?></b><span><?= h($structureStat['label']) ?></span></div>
		</div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
</div>
