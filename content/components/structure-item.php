<?php defined('OPTV') or die(); ?>
<?php
/**
 * Adapter: an electoral period, a session or an agenda item onto the shared entity card.
 *
 * The compact form of the three structural types. They are no platform entities and have no preview node, so this file turns a structure node (modules/entities/structure.php) into what content/components/entity-item.php draws: what stands above the name, the name, and when it took place.
 *
 * @var array $structureItem         A structure node.
 * @var array $structureItemOptions  All optional:
 *      step           string  'previous' | 'next', see entity-item.php.
 *      showThumbnail  bool    Render the type icon (default true; a list in which every card has the same type opts out).
 *      classes        string  Extra classes on the wrapper (default 'col').
 */

require_once(__DIR__ . '/../../modules/utilities/security.php');
require_once(__DIR__ . '/../../modules/utilities/structure-labels.php');

$structureNode = $structureItem ?? [];
$structureOptions = $structureItemOptions ?? [];

$entityItem = [
	'type' => $structureNode['type'] ?? '',
	'id' => $structureNode['id'] ?? '',
	'label' => optvStructureLabel($structureNode),
	'href' => $structureNode['href'] ?? '',
];
$entityItemOptions = [
	'showThumbnail' => $structureOptions['showThumbnail'] ?? true,
];
foreach (['step', 'classes'] as $structureOptionName) {
	if (isset($structureOptions[$structureOptionName])) {
		$entityItemOptions[$structureOptionName] = $structureOptions[$structureOptionName];
	}
}

switch ($entityItem['type']) {
	case 'electoralPeriod':
		$entityItemOptions['typeLabel'] = $structureNode['parliamentLabel'] ?? '';
		$entityItem['secondaryLabel'] = optvStructureDateLabel($structureNode);
		break;
	case 'session':
		$entityItemOptions['typeLabel'] = optvStructureDateLabel($structureNode);
		$entityItemOptions['timeLabel'] = optvStructureTimeLabel($structureNode);
		break;
	case 'agendaItem':
		// An agenda item that has no number of its own (the opening of the sitting) is named once.
		if (($structureNode['officialTitle'] ?? '') !== ($structureNode['title'] ?? '')) {
			$entityItemOptions['typeLabel'] = $structureNode['officialTitle'] ?? '';
		}
		$entityItemOptions['timeLabel'] = optvStructureTimeLabel($structureNode);
		break;
}

include(__DIR__ . '/entity-item.php');
