<?php defined('OPTV') or die(); ?>
<?php
// Sidebar navigation for manage section
require_once(__DIR__ . '/../../../modules/utilities/security.php');
?>
<aside class="sticky-sidebar">
    <!-- Mobile Navigation -->
    <div class="d-lg-none w-100 mb-3">
        <div class="dropdown w-100">
            <button class="btn btn-light w-100 text-start d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <div>
                    <i class="icon-menu me-2"></i>
                    <?= L::menu(); ?>
                </div>
                <i class="icon-down-open-big"></i>
            </button>
            <div class="dropdown-menu w-100">
                <!-- Dashboard -->
                <a href="<?= $config["dir"]["root"] ?>/manage" 
                   class="dropdown-item <?= ($page == "manage") ? "active" : "" ?>">
                    <i class="icon-th-large-1 me-2"></i>
                    <?= L::dashboard(); ?>
                </a>

                <!-- Personal Settings -->
                <?php if (!empty($config["allow"]["notifications"])): ?>
                <a href="<?= $config["dir"]["root"] ?>/manage/alerts"
                   class="dropdown-item <?= ($page == "manage-alerts") ? "active" : "" ?>">
                    <i class="icon-bell-fill me-2"></i>
                    <?= L::alertManageTitle(); ?>
                </a>
                <?php endif; ?>
                <?php if (!empty($config["allow"]["playlists"])): ?>
                <a href="<?= $config["dir"]["root"] ?>/manage/playlists"
                   class="dropdown-item <?= ($page == "manage-playlists") ? "active" : "" ?>">
                    <i class="icon-list-numbered me-2"></i>
                    <?= L::playlistManageTitle(); ?>
                </a>
                <?php endif; ?>
                <a href="<?= $config["dir"]["root"] ?>/manage/users/<?= $_SESSION["userdata"]["id"] ?>"
                   class="dropdown-item <?= ($page == "manage-users" && isset($_REQUEST["id"]) && (string)$_REQUEST["id"] === (string)$_SESSION["userdata"]["id"]) ? "active" : "" ?>">
                    <i class="icon-user me-2"></i>
                    <?= L::personalSettings(); ?>
                </a>

                <!-- Contents -->
                <div class="dropdown-header text-uppercase text-muted"><?= L::contents(); ?></div>
                <a href="<?= $config["dir"]["root"] ?>/manage/media" 
                   class="dropdown-item <?= ($page == "manage-media") ? "active" : "" ?>">
                    <i class="icon-play me-2"></i>
                    <?= L::manageMedia(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/entities" 
                   class="dropdown-item <?= ($page == "manage-entities") ? "active" : "" ?>">
                    <i class="icon-tags me-2"></i>
                    <?= L::manageEntities(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/structure" 
                   class="dropdown-item <?= (strpos($page, "manage-structure") === 0) ? "active" : "" ?>">
                    <i class="icon-flow-cascade me-2"></i>
                    <?= L::manageStructure(); ?>
                </a>

                <!-- Administration -->
                <div class="dropdown-header text-uppercase text-muted"><?= L::administration(); ?></div>
                <a href="<?= $config["dir"]["root"] ?>/manage/users" 
                   class="dropdown-item <?= ($page == "manage-users" && (!isset($_REQUEST["id"]) || (string)$_REQUEST["id"] !== (string)$_SESSION["userdata"]["id"])) ? "active" : "" ?>">
                    <i class="icon-users me-2"></i>
                    <?= L::manageUsers(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/import" 
                   class="dropdown-item <?= ($page == "manage-import") ? "active" : "" ?>">
                    <i class="icon-upload me-2"></i>
                    <?= L::manageImport(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/conflicts" 
                   class="dropdown-item <?= ($page == "manage-conflicts") ? "active" : "" ?>">
                    <i class="icon-attention me-2"></i>
                    <?= L::manageConflicts(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/entitySuggestions" 
                   class="dropdown-item <?= ($page == "manage-entitySuggestions") ? "active" : "" ?>">
                    <i class="icon-lightbulb me-2"></i>
                    <?= L::manageEntitySuggestions(); ?>
                </a>
                <a href="<?= $config["dir"]["root"] ?>/manage/settings"
                   class="dropdown-item <?= ($page == "manage-settings") ? "active" : "" ?>">
                    <i class="icon-cogs me-2"></i>
                    <?= L::platformSettings(); ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Desktop Navigation -->
    <div class="d-none d-lg-block">
        <div class="mb-0">
            <ul class="nav nav-pills flex-column mb-auto">
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage" 
                       class="nav-link <?= ($page == "manage") ? "active" : "" ?>">
                        <i class="icon-th-large-1 me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::dashboard()) ?>"><?= L::dashboard(); ?></span>
                    </a>
                </li>
            </ul>
        </div>
        <hr>

        <!-- Personal Settings -->
        <div class="mb-0">
            <ul class="nav nav-pills flex-column mb-auto">
                <?php if (!empty($config["allow"]["notifications"])): ?>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/alerts"
                       class="nav-link <?= ($page == "manage-alerts") ? "active" : "" ?>">
                        <i class="icon-bell-fill me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::alertManageTitle()) ?>"><?= L::alertManageTitle(); ?></span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (!empty($config["allow"]["playlists"])): ?>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/playlists"
                       class="nav-link <?= ($page == "manage-playlists") ? "active" : "" ?>">
                        <i class="icon-list-numbered me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::playlistManageTitle()) ?>"><?= L::playlistManageTitle(); ?></span>
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/users/<?= $_SESSION["userdata"]["id"] ?>"
                       class="nav-link <?= ($page == "manage-users" && isset($_REQUEST["id"]) && (string)$_REQUEST["id"] === (string)$_SESSION["userdata"]["id"]) ? "active" : "" ?>">
                        <i class="icon-user me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::personalSettings()) ?>"><?= L::personalSettings(); ?></span>
                    </a>
                </li>
            </ul>
        </div>
        <hr>

        <!-- Contents -->
        <div class="mb-0">
            <div class="mb-2 ps-3 text-uppercase text-muted"><?= L::contents(); ?></div>
            <ul class="nav nav-pills flex-column mb-auto">
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/media" 
                       class="nav-link <?= ($page == "manage-media") ? "active" : "" ?>">
                        <i class="icon-play me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageMedia()) ?>"><?= L::manageMedia(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/entities" 
                       class="nav-link <?= ($page == "manage-entities") ? "active" : "" ?>">
                        <i class="icon-tags me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageEntities()) ?>"><?= L::manageEntities(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/structure" 
                       class="nav-link <?= (strpos($page, "manage-structure") === 0) ? "active" : "" ?>">
                        <i class="icon-flow-cascade me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageStructure()) ?>"><?= L::manageStructure(); ?></span>
                    </a>
                </li>
            </ul>
        </div>
        <hr>

        <!-- Administration -->
        <div class="mb-0">
            <div class="mb-2 ps-3 text-uppercase text-muted"><?= L::administration(); ?></div>
            <ul class="nav nav-pills flex-column mb-auto">
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/users" 
                       class="nav-link <?= ($page == "manage-users" && (!isset($_REQUEST["id"]) || (string)$_REQUEST["id"] !== (string)$_SESSION["userdata"]["id"])) ? "active" : "" ?>">
                        <i class="icon-users me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageUsers()) ?>"><?= L::manageUsers(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/import" 
                       class="nav-link <?= ($page == "manage-import") ? "active" : "" ?>">
                        <i class="icon-upload me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageImport()) ?>"><?= L::manageImport(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/conflicts" 
                       class="nav-link <?= ($page == "manage-conflicts") ? "active" : "" ?>">
                        <i class="icon-attention me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageConflicts()) ?>"><?= L::manageConflicts(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/entitySuggestions" 
                       class="nav-link <?= ($page == "manage-entitySuggestions") ? "active" : "" ?>">
                        <i class="icon-lightbulb me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::manageEntitySuggestions()) ?>"><?= L::manageEntitySuggestions(); ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= $config["dir"]["root"] ?>/manage/settings"
                       class="nav-link <?= ($page == "manage-settings") ? "active" : "" ?>">
                        <i class="icon-cogs me-2"></i>
                        <span class="nav-label" data-label="<?= hAttr(L::platformSettings()) ?>"><?= L::platformSettings(); ?></span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</aside>