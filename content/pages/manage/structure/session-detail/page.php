<?php defined('OPTV') or die(); ?>
<?php $this->layout('layout/admin') ?>
<?php 
    // Get session data
    $sessionData = $apiResult["data"];

    // Get ID parts
    $idParts = optvParseStringId($sessionData["id"] ?? "");
    
    // The form edits the wall clock of each value and hands its UTC offset back on save: a stored "2026-11-24T10:00:00+01:00" is shown as 10:00 and written back with +01:00. A value stored without an offset is written back without one.
    $sessionDateFields = [];
    foreach (["SessionDateStart", "SessionDateEnd"] as $sessionDateField) {
        $storedDate = (string) ($sessionData[$sessionDateField] ?? "");
        $sessionDateFields[$sessionDateField] = [
            "value" => optvFormatDate($storedDate, 'Y-m-d\TH:i:s'),
            "offset" => preg_match('/:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/', $storedDate) ? optvFormatDate($storedDate, 'P') : "",
        ];
    }

 ?>

<main class="container-fluid subpage">
    <div class="row">
        <?php include_once(__DIR__ . '/../../sidebar.php'); ?>
        <div class="sidebar-content">
            <div class="row" style="position: relative; z-index: 1">
                <div class="col-12">
					<ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="data-tab" data-bs-toggle="tab" data-bs-target="#data" role="tab" aria-controls="data" aria-selected="true"><span class="icon-th-list"></span> <?= L::data(); ?></a>
                        </li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane bg-white fade show active" id="data" role="tabpanel" aria-labelledby="data-tab">
                            <form id="sessionForm" class="needs-validation" novalidate>
                                <input type="hidden" name="id" value="<?= h($sessionData["SessionID"]); ?>">
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="SessionDateStart" class="form-label"><?= L::dateStart(); ?></label>
                                            <input type="datetime-local" step="1" class="form-control" id="SessionDateStart" name="SessionDateStart"
                                                   value="<?= hAttr($sessionDateFields["SessionDateStart"]["value"]); ?>" data-offset="<?= hAttr($sessionDateFields["SessionDateStart"]["offset"]); ?>">
                                            <div class="invalid-feedback">
                                                <?= L::messageErrorFieldRequired(); ?>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label for="SessionDateEnd" class="form-label"><?= L::dateEnd(); ?></label>
                                            <input type="datetime-local" step="1" class="form-control" id="SessionDateEnd" name="SessionDateEnd"
                                                   value="<?= hAttr($sessionDateFields["SessionDateEnd"]["value"]); ?>" data-offset="<?= hAttr($sessionDateFields["SessionDateEnd"]["offset"]); ?>">
                                            <div class="invalid-feedback">
                                                <?= L::messageErrorFieldRequired(); ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <table class="table mt-3 mt-md-0 mb-2 mb-md-0" style="border: 1px solid var(--border-color);">
                                            <tr>
                                                <td>ID:</td>
                                                <td><?= h($sessionData["SessionID"]); ?></td>
                                            </tr>
                                            <tr>
                                                <td><?= L::parliament(); ?>:</td>
                                                <td><?= h($sessionData["ParliamentLabel"]); ?></td>
                                            </tr>
                                            <tr>
                                                <td><?= L::electoralPeriod(); ?>:</td>
                                                <td><?= h($sessionData["ElectoralPeriodNumber"]); ?></td>
                                            </tr>
                                            <tr>
                                                <td><?= L::session(); ?>:</td>
                                                <td><?= h($sessionData["SessionNumber"]); ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>

                                <hr>
                                <!-- Message container -->
                                <div id="formMessage" class="alert mb-3" style="display: none;"></div>

                                <div class="row">
                                    <div class="col-12">
                                        <div class="row g-2">
                                            <div class="col-6 col-sm-auto">
                                                <button type="submit" class="btn btn-primary w-100" id="saveButton" disabled><span class="icon-ok"></span> <?= L::save(); ?></button>
                                            </div>
                                            <div class="col-6 col-sm-auto">
                                                <button type="button" class="btn btn-secondary w-100" id="cancelButton" disabled><span class="icon-cancel"></span> <?= L::cancel(); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script type="text/javascript">
$(function() {
    const form = document.getElementById('sessionForm');
    const saveButton = document.getElementById('saveButton');
    const cancelButton = document.getElementById('cancelButton');
    
    // Store initial form state
    let initialFormState = {
        SessionDateStart: form.SessionDateStart.value,
        SessionDateEnd: form.SessionDateEnd.value
    };
    
    // Function to check if form has changed
    function checkFormChanges() {
        const currentState = {
            SessionDateStart: form.SessionDateStart.value,
            SessionDateEnd: form.SessionDateEnd.value
        };
        
        const hasChanges = Object.keys(initialFormState).some(key => {
            return initialFormState[key] !== currentState[key];
        });
        
        saveButton.disabled = !hasChanges;
        cancelButton.disabled = !hasChanges;
    }
    
    // Add change event listeners to all form inputs
    form.querySelectorAll('input').forEach(input => {
        input.addEventListener('change', function() {
            // Clear validation state for this field
            this.classList.remove('is-invalid');
            const feedback = this.nextElementSibling;
            if (feedback && feedback.classList.contains('invalid-feedback')) {
                feedback.textContent = '';
            }
            checkFormChanges();
        });
        input.addEventListener('input', function() {
            // Clear validation state for this field
            this.classList.remove('is-invalid');
            const feedback = this.nextElementSibling;
            if (feedback && feedback.classList.contains('invalid-feedback')) {
                feedback.textContent = '';
            }
            checkFormChanges();
        });
    });
    
    // Handle form reset
    cancelButton.addEventListener('click', function() {
        form.reset();
        // Clear all validation states
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
        // Clear form message
        const formMessage = document.getElementById('formMessage');
        formMessage.style.display = 'none';
        formMessage.textContent = '';
        formMessage.className = 'alert mb-3';
        checkFormChanges();
    });
    
    form.addEventListener('submit', function(event) {
        event.preventDefault();
        event.stopPropagation();
        
        // Clear previous messages
        const formMessage = document.getElementById('formMessage');
        formMessage.style.display = 'none';
        formMessage.textContent = '';
        formMessage.className = 'alert mb-3';
        
        // Clear all validation states
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');

        // Only changed fields are sent. Each goes back as the wall clock shown in the form plus the offset the stored value carried, so the time passes through neither the browser's nor the server's timezone.
        const data = { id: new FormData(form).get('id') };
        let hasEmptyField = false;
        ['SessionDateStart', 'SessionDateEnd'].forEach(key => {
            const input = form.elements[key];
            if (input.value === initialFormState[key]) {
                return;
            }
            if (!input.value) {
                input.classList.add('is-invalid');
                input.nextElementSibling.textContent = <?= json_encode(L::messageErrorFieldRequired(), JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?>;
                hasEmptyField = true;
                return;
            }
            // A datetime-local value omits the seconds when they are zero.
            const wallClock = input.value.length === 16 ? input.value + ':00' : input.value;
            data[key] = wallClock + input.dataset.offset;
        });
        if (hasEmptyField || Object.keys(data).length === 1) {
            return;
        }

        // Debug log
        console.log('Form submission data:', data);

        // Disable buttons during submission
        saveButton.disabled = true;
        cancelButton.disabled = true;

        $.ajax({
            url: '<?= $config["dir"]["root"] ?>/api/v1/',
            method: 'POST',
            data: {
                action: 'changeItem',
                itemType: 'session',
                ...data
            },
            success: function(response) {
                if (response.meta.requestStatus === 'success') {
                    // Show success message
                    formMessage.textContent = '<?= L::messageEditSuccess(); ?>';
                    formMessage.className = 'alert alert-success mb-3';
                    formMessage.style.display = 'block';
                    
                    // Update initial state to match current form state
                    initialFormState = {
                        SessionDateStart: form.SessionDateStart.value,
                        SessionDateEnd: form.SessionDateEnd.value
                    };
                    
                    // Disable buttons since form is now in sync
                    saveButton.disabled = true;
                    cancelButton.disabled = true;
                } else {
                    // Handle validation errors
                    response.errors.forEach(function(error) {
                        if (error.meta && error.meta.domSelector) {
                            const $field = $(error.meta.domSelector);
                            $field.addClass('is-invalid');
                            $field.siblings('.invalid-feedback').html(error.detail);
                        } else {
                            // Show general error in response div
                            formMessage
                                .removeClass('alert-success')
                                .addClass('alert-danger')
                                .show()
                                .html(error.detail);
                        }
                    });
                    
                    // Re-enable buttons
                    saveButton.disabled = false;
                    cancelButton.disabled = false;
                }
            },
            error: function(xhr, status, error) {
                // Show error message
                formMessage.textContent = '<?= L::messageEditError(); ?>: ' + error;
                formMessage.className = 'alert alert-danger mb-3';
                formMessage.style.display = 'block';
                
                // Re-enable buttons
                saveButton.disabled = false;
                cancelButton.disabled = false;
            }
        });
    });
});
</script>
 