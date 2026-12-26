<?php defined('OPTV') or die(); ?>
<?php $this->layout('layout/default') ?>
<?php
require_once(__DIR__ . '/../../../modules/utilities/entities.php');
require_once(__DIR__ . '/../../../modules/utilities/structure-labels.php');
$flatDataArray = flattenEntityJSON($apiResult["data"]);

// The session as a structure node, for the name and the times in the header.
$sessionNode = [
	"type" => "session",
	"number" => $apiResult["data"]["attributes"]["number"],
	"dateStart" => $apiResult["data"]["attributes"]["dateStart"],
	"dateEnd" => $apiResult["data"]["attributes"]["dateEnd"],
];
$sessionElectoralPeriod = $apiResult["data"]["relationships"]["electoralPeriod"]["data"];
$sessionAgendaItems = $structure["agendaItems"] ?? [];
?>
<main class="container-fluid subpage">
	<div class="detailsHeader">
		<div class="row" style="position: relative; z-index: 1">
			<div class="col-12">
				<div class="row align-items-center">
					<div class="col flex-grow-0 d-none d-sm-block detailsThumbnailContainer">
						<div class="rounded-circle">
							<span class="typeIcon" data-type="session"></span>
						</div>
					</div>
					<div class="col">
						<?php
						$structurePath = [
							["label" => $apiResult["data"]["attributes"]["parliamentLabel"]],
							[
								"type" => "electoralPeriod",
								"label" => optvStructureLabel(["type" => "electoralPeriod", "number" => $sessionElectoralPeriod["attributes"]["number"]]),
								"href" => $config["dir"]["root"]."/electoralPeriod/".$sessionElectoralPeriod["id"],
							],
						];
						include(__DIR__."/../../components/structure-path.php");
						?>
						<h2 class="mt-2"><?= h(optvStructureLabel($sessionNode)) ?></h2>
						<div class="structureWhen"><span><?= h(optvStructureDateLabel($sessionNode)) ?></span><?php if (optvStructureTimeLabel($sessionNode) !== '') { ?><span class="structureTime"><span class="icon-clock-1" aria-hidden="true"></span><?= h(optvStructureTimeLabel($sessionNode)) ?></span><?php } ?></div>
					</div>
					<?php if (!empty($structure["previous"]) || !empty($structure["next"])) { ?>
					<div class="col-12 col-xl-auto structureSteps">
						<?php
						// The session before and the one after, as the same card the lists use.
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
					<a class="nav-link active" id="agendaItems-tab" data-bs-toggle="tab" data-bs-target="#agendaItems" role="tab" aria-controls="agendaItems" aria-selected="true"><span class="icon-type-agenda-item"></span><span class="nav-item-label"><?= L::agendaItems() ?></span><?php if (isset($structure["agendaItemCount"])) { ?><span class="nav-item-count"><?= h(number_format($structure["agendaItemCount"])) ?></span><?php } ?></a>
				</li>
				<li class="nav-item">
					<a class="nav-link" id="media-tab" data-bs-toggle="tab" data-bs-target="#media" role="tab" aria-controls="media" aria-selected="false"><span class="icon-type-speech"></span><span class="nav-item-label"><?= L::relatedMedia() ?></span><?php if (isset($structure["speechCount"])) { ?><span class="nav-item-count"><?= h(number_format($structure["speechCount"])) ?></span><?php } ?></a>
				</li>
				<?php if (!empty($config["allow"]["statistics"])) { ?>
				<li class="nav-item">
					<a class="nav-link" id="statistics-tab" data-bs-toggle="tab" data-bs-target="#statistics" role="tab" aria-controls="statistics" aria-selected="false"><span class="nav-item-label"><?= L::statistics() ?></span></a>
				</li>
				<?php } ?>
				<li class="nav-item ms-auto">
					<a class="nav-link" id="data-tab" data-bs-toggle="tab" data-bs-target="#data" role="tab" aria-controls="data" aria-selected="true"><span class="icon-download"></span><span class="nav-item-label d-none d-sm-inline"><?= L::data() ?></span></a>
				</li>
			</ul>
			<div class="tab-content modern-tabs">
				<div class="tab-pane fade show active" id="agendaItems" role="tabpanel" aria-labelledby="agendaItems-tab">
					<div class="row">
						<div class="col-12 col-lg-9">
							<div class="structureList">
							<?php
							// The agenda in the order of the sitting. The page says which session and which day this is, so an item shows neither.
							foreach ($sessionAgendaItems as $structureItem) {
								$structureItemOptions = ["showDate" => false];
								include(__DIR__."/../../components/structure-item-large.php");
							}
							?>
							</div>
						</div>
						<aside class="col-12 col-lg-3 structureSidebar"></aside>
					</div>
				</div>
				<div class="tab-pane fade" id="media" role="tabpanel" aria-labelledby="media-tab">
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
					$scopeStatsParam = 'sessionID';
					$scopeStatsValue = $data['id'] ?? '';
					include_once(__DIR__ . '/../../components/scope-statistics.php');
					?>
				</div>
				<?php } ?>
				<div class="tab-pane fade bg-white" id="data" role="tabpanel" aria-labelledby="data-tab">
					<div class="bg-white border p-3">
						<?php
						$entityDataFormatLinks = [
							"IIIF Manifest" => $apiResult["data"]["links"]["self"] . "?format=iiif",
							"Akoma Ntoso" => $apiResult["data"]["links"]["self"] . "?format=akn",
							"ParlaMint" => $apiResult["data"]["links"]["self"] . "?format=parlamint",
						];
						include_once(__DIR__ . '/../../components/entity-data.php');
						?>
					</div>
				</div>
			</div>
		</div>
	</div>
</main>
<script type="text/javascript" src="<?= $config["dir"]["root"] ?>/content/client/js/media-results.js?v=<?= $config["version"] ?>"></script>
<script type="text/javascript">
	$(document).ready( function() {
		updateMediaList(<?= json_encode("sessionID=" . $apiResult["data"]["id"] . "&sort=topic-asc", JSON_HEX_QUOT | JSON_HEX_APOS) ?>);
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