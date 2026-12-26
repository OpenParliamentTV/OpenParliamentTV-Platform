<?php defined('OPTV') or die(); ?>
<?php $this->layout('layout/default') ?>
<?php
require_once(__DIR__ . '/../../../modules/utilities/entities.php');
require_once(__DIR__ . '/../../../modules/utilities/structure-labels.php');
$flatDataArray = flattenEntityJSON($apiResult["data"]);

// The agenda item as a structure node: its times and the number of its speeches come from its speeches.
$agendaItemNode = $structure["item"] ?? [
	"type" => "agendaItem",
	"title" => $apiResult["data"]["attributes"]["title"],
	"officialTitle" => $apiResult["data"]["attributes"]["officialTitle"],
];
$agendaItemSession = $apiResult["data"]["relationships"]["session"]["data"];
$agendaItemElectoralPeriod = $apiResult["data"]["relationships"]["electoralPeriod"]["data"];
?>
<main class="container-fluid subpage">
	<div class="detailsHeader">
		<div class="row" style="position: relative; z-index: 1">
			<div class="col-12">
				<div class="row align-items-center">
					<div class="col flex-grow-0 d-none d-sm-block detailsThumbnailContainer">
						<div class="rounded-circle">
							<span class="typeIcon" data-type="agendaItem"></span>
						</div>
					</div>
					<div class="col">
						<?php
						$structurePath = [
							["label" => $apiResult["data"]["attributes"]["parliamentLabel"]],
							[
								"type" => "electoralPeriod",
								"label" => optvStructureLabel(["type" => "electoralPeriod", "number" => $agendaItemElectoralPeriod["attributes"]["number"]]),
								"href" => $config["dir"]["root"]."/electoralPeriod/".$agendaItemElectoralPeriod["id"],
							],
							[
								"type" => "session",
								"label" => optvStructureLabel(["type" => "session", "number" => $agendaItemSession["attributes"]["number"]]),
								"href" => $config["dir"]["root"]."/session/".$agendaItemSession["id"],
							],
						];
						include(__DIR__."/../../components/structure-path.php");
						?>
						<?php if ($agendaItemNode["officialTitle"] !== $agendaItemNode["title"]) { ?>
						<div class="mt-2"><?= h($agendaItemNode["officialTitle"]) ?></div>
						<h2><?= h($agendaItemNode["title"]) ?></h2>
						<?php } else { ?>
						<h2 class="mt-2"><?= h($agendaItemNode["title"]) ?></h2>
						<?php } ?>
						<?php if (optvStructureDateLabel($agendaItemNode) !== '') { ?>
						<div class="structureWhen"><span><?= h(optvStructureDateLabel($agendaItemNode)) ?></span><?php if (optvStructureTimeLabel($agendaItemNode) !== '') { ?><span class="structureTime"><span class="icon-clock-1" aria-hidden="true"></span><?= h(optvStructureTimeLabel($agendaItemNode)) ?></span><?php } ?></div>
						<?php } ?>
					</div>
					<?php if (!empty($structure["previous"]) || !empty($structure["next"])) { ?>
					<div class="col-12 col-xl-auto structureSteps">
						<?php
						// The agenda item before and the one after in the session, as the same card the lists use.
						foreach (["previous", "next"] as $structureStep) {
							if (empty($structure[$structureStep])) {
								continue;
							}
							$structureItem = $structure[$structureStep];
							$structureItemOptions = ["step" => $structureStep, "classes" => ""];
							include(__DIR__."/../../components/structure-item.php");
						}
						?>
					</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
	<div class="row">
		<div class="col-12">
			<ul class="nav nav-tabs modern-tabs" role="tablist">
				<li class="nav-item">
					<a class="nav-link active" id="media-tab" data-bs-toggle="tab" href="#media" role="tab" aria-controls="media" aria-selected="true"><span class="icon-type-speech"></span><span class="nav-item-label"><?= L::relatedMedia() ?></span><?php if (isset($agendaItemNode["speechCount"])) { ?><span class="nav-item-count"><?= h(number_format($agendaItemNode["speechCount"])) ?></span><?php } ?></a>
				</li>
				<?php if (!empty($config["allow"]["statistics"])) { ?>
				<li class="nav-item">
					<a class="nav-link" id="statistics-tab" data-bs-toggle="tab" href="#statistics" role="tab" aria-controls="statistics" aria-selected="false"><span class="nav-item-label"><?= L::statistics() ?></span></a>
				</li>
				<?php } ?>
				<li class="nav-item ms-auto">
					<a class="nav-link" id="data-tab" data-bs-toggle="tab" href="#data" role="tab" aria-controls="data" aria-selected="true"><span class="icon-download"></span><span class="nav-item-label d-none d-sm-inline"><?= L::data() ?></span></a>
				</li>
			</ul>
			<div class="tab-content modern-tabs">
				<div class="tab-pane fade show active" id="media" role="tabpanel" aria-labelledby="media-tab">
					<div id="speechListContainer">
						<div class="resultWrapper"></div>
						<div class="loadingIndicator">
							<div class="workingSpinner" style="position: fixed; top: 65%;"></div>
						</div>
					</div>
				</div>
				<?php if (!empty($config["allow"]["statistics"])) { ?>
				<div class="tab-pane fade" id="statistics" role="tabpanel" aria-labelledby="statistics-tab">
					<?php
					$scopeStatsParam = 'agendaItemID';
					$scopeStatsValue = $data['id'] ?? '';
					include_once(__DIR__ . '/../../components/scope-statistics.php');
					?>
				</div>
				<?php } ?>
				<div class="tab-pane fade bg-white" id="data" role="tabpanel" aria-labelledby="data-tab">
					<div class="bg-white border p-3">
						<?php include_once(__DIR__ . '/../../components/entity-data.php'); ?>
					</div>
				</div>
			</div>
		</div>
	</div>
</main>
<script type="text/javascript" src="<?= $config["dir"]["root"] ?>/content/client/js/media-results.js?v=<?= $config["version"] ?>"></script>
<script type="text/javascript">
	$(document).ready( function() {
		<?php $actualAgendaItemIDParts = explode("-", $apiResult["data"]["id"]); ?>
		updateMediaList(<?= json_encode("agendaItemID=" . $actualAgendaItemIDParts[1] . "&sort=date-asc", JSON_HEX_QUOT | JSON_HEX_APOS) ?>);
		$('#dataTable').bootstrapTable({
			classes: 'table-striped table-bordered',
			showToggle: false,
			multiToggleDefaults: [],
			search: true,
			searchAlign: 'left',
			buttonsAlign: 'right',
			showExport: true,
			exportDataType: 'basic',
			exportTypes: ['csv', 'excel', 'txt', 'json'],
			exportOptions: {
				htmlContent: true,
				excelstyles: ['mso-data-placement', 'color', 'background-color'],
				fileName: 'Export',
				onCellHtmlData: function(cell, rowIndex, colIndex, htmlData) {
					var cleanedString = cell.html().replace(/<br\s*[\/]?>/gi, "\r\n");
					//htmlData = cleanedString;
					return htmlData;
				}
			},
			sortName: false,
			cardView: false,
			locale: <?= json_encode($lang, JSON_HEX_QUOT | JSON_HEX_APOS) ?>
		});
	});
</script>