<?php
include_once '../bootstrap.php';

validatePermission('reviewer');

use DataAccess\EvaluationsDao;
use DataAccess\UploadsDao;
use DataAccess\UsersDao;

use Model\Evaluation;
use Model\EvaluationRubric;
use Model\EvaluationRubricItem;
use Model\RubricItem;
use Model\RubricItemOption;
use DataAccess\RubricsDao;


/* =========================================================================
 *  External JS dependencies
 * ========================================================================= */

$js = array(
   "https://cdn.ckeditor.com/ckeditor5/31.1.0/classic/ckeditor.js"
);


/* =========================================================================
 *  DAO initialisation & data loading
 * ========================================================================= */

$evaluationsDao = new EvaluationsDao($dbConn, $logger);
$usersDao = new UsersDao($dbConn, $logger); //Need first name, last name
$uploadsDao = new UploadsDao($dbConn, $logger);//Need upload name and upload file path
$rubricsDao = new RubricsDao($dbConn, $logger);

// Evaluations assigned to the current reviewer
$evaluations = $evaluationsDao->getEvaluationsByReviewerUserId($_SESSION['userID']);

//Check if the user attempting to access an evaluation owns the evaluation or is admin
//Enforces permissions
//Requires dao loading
/*
Todo, unless we want to allow reviewers to access other peoples evaluations (feature not bug?)
*/

// Detect view-only mode (used when admin views a completed evaluation)
$isViewMode = isset($_GET['viewMode']) && $_GET['viewMode'] === '1';

// View-mode metadata (student / reviewer / rubric names for the info card)
$viewStudentName  = '';
$viewReviewerName = '';
$viewRubricName   = '';


/* =========================================================================
 *  HELPER FUNCTIONS — rendering individual evaluation items & options
 * ========================================================================= */

/**
 * Render a single option button (radio + label) for a rubric item.
 *
 * @param object $opt             The RubricItemOption model
 * @param string $inputName       The HTML input `name` attribute (e.g. "answers[<id>]")
 * @param string $rawId           The rubric-item ID (used to build unique element IDs)
 * @param string|null $currentOptionId  The currently-selected option ID (if any)
 * @param bool   $isViewMode      When true, the input is disabled (read-only)
 */
function renderOptionButton($opt, $inputName, $rawId, $currentOptionId, $isViewMode = false) { ?>
    <input class="btn-check" type="radio"
           name="<?= htmlspecialchars($inputName) ?>"
           id="<?= htmlspecialchars($rawId . '_' . $opt->getId()) ?>"
           value="<?= htmlspecialchars($opt->getId()) ?>"
           <?= ($currentOptionId == $opt->getId() ? 'checked' : '') ?>
           <?= $isViewMode ? 'disabled' : 'required' ?>>
    <label class="btn rubric-btn w-100 h-100 d-flex align-items-center justify-content-center text-center p-3"
           for="<?= htmlspecialchars($rawId . '_' . $opt->getId()) ?>">
        <?= htmlspecialchars($opt->getTitle()) ?>
    </label>
<?php }


/**
 * Render a complete evaluation item card: header, description, option
 * buttons (laid out differently depending on count), and comment textarea.
 *
 * @param object       $item            The rubric item model
 * @param array|null   $options         Array of RubricItemOption models
 * @param string|null  $currentOptionId Currently-selected option ID
 * @param string       $currentComment  Existing comment text
 * @param string       $rawId           The rubric-item ID
 * @param string       $name            HTML input name for the answers radio group
 * @param bool         $isViewMode      When true, inputs are disabled and comments are read-only
 */
function renderEvaluationItem($item, $options, $currentOptionId, $currentComment, $rawId, $name, $isViewMode = false) {
    $optionCount = $options ? count($options) : 0;
    ?>
    <div class="row mb-5">
        <div class="card col-12 p-0 border-primary">

            <!-- Item header -->
            <div class="card-header bg-primary text-white mb-1">
                <strong><?= htmlspecialchars($item->getName()) ?></strong>
            </div>

            <div class="card-body">

                <!-- Item description -->
                <div class="mb-4">
                    <?= $item->getDescription() ?>
                </div>

                <?php
                /* ---------------------------------------------------------
                 *  Options layout — more than 2 options:
                 *  render as a full-width flex row, comments span full width below
                 * --------------------------------------------------------- */
                if ($optionCount > 2): ?>
                    <div class="d-flex w-100 gap-2 mb-4 flex-wrap">
                        <?php foreach ($options as $opt): ?>
                            <div class="flex-fill" style="flex-basis: 0; min-width: 150px;">
                                <?php renderOptionButton($opt, $name, $rawId, $currentOptionId, $isViewMode); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <?php
                    /* ---------------------------------------------------------
                     *  Options layout — 1 or 2 options:
                     *  render in a narrower column with the comment box beside them
                     * --------------------------------------------------------- */
                    if ($optionCount > 0 && $optionCount <= 2): ?>
                        <div class="col-md-5 d-flex flex-column gap-3 mb-3 mb-md-0">
                            <?php foreach ($options as $opt): ?>
                                <div class="flex-fill">
                                    <?php renderOptionButton($opt, $name, $rawId, $currentOptionId, $isViewMode); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="col-md-7">
                            <?php if ($isViewMode): ?>
                                <label class="mb-2"><strong>Comments:</strong></label>
                                <div class="readonly-comment"><?= !empty($currentComment) ? $currentComment : '<em class="text-muted">No comments provided.</em>' ?></div>
                            <?php else: ?>
                                <label class="mb-2" for="<?= htmlspecialchars('comments_' . $rawId) ?>">
                                    <strong>Add Comments <?= $item->getCommentRequired() ? '<span class="text-danger">*</span>' : '' ?>:</strong>
                                </label>
                                <textarea class="form-control item-comments" style="field-sizing: content;" id="<?= htmlspecialchars('comments_' . $rawId) ?>" name="<?= htmlspecialchars('comments[' . $rawId . ']') ?>" <?= $item->getCommentRequired() ? 'required' : '' ?>><?= htmlspecialchars($currentComment) ?></textarea>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <!-- Full-width comment box (used when there are 0 or >2 options) -->
                        <div class="col-12">
                            <?php if ($isViewMode): ?>
                                <label class="mb-2"><strong>Comments:</strong></label>
                                <div class="readonly-comment"><?= !empty($currentComment) ? $currentComment : '<em class="text-muted">No comments provided.</em>' ?></div>
                            <?php else: ?>
                                <label class="mb-2" for="<?= htmlspecialchars('comments_' . $rawId) ?>">
                                    <strong>Add Comments <?= $item->getCommentRequired() ? '<span class="text-danger">*</span>' : '' ?>:</strong> 
                                </label>
                                <textarea class="form-control item-comments" style="field-sizing: content;" id="<?= htmlspecialchars('comments_' . $rawId) ?>" name="<?= htmlspecialchars('comments[' . $rawId . ']') ?>" <?= $item->getCommentRequired() ? 'required' : '' ?>><?= htmlspecialchars($currentComment) ?></textarea>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>
<?php }


/**
 * Render the evaluation status banner.
 *
 * Shows an alert describing the current highest status of the evaluation.
 * The verb phrase is adjusted per status arrangement:
 *   1 (Pending)   → "is currently Pending"         (no date shown)
 *   2 (Draft)     → "was saved as a Draft on …"
 *   3 (Submitted) → "was Submitted on …"
 *
 * @param object|false $highestStatusFlag  The EvaluationFlag model (or false if none)
 */
function renderStatusBanner($highestStatusFlag) {
    if (!$highestStatusFlag) return;
    $arr        = $highestStatusFlag->getArrangement();
    $isSubmitted = $arr >= 3;
    $alertClass = $isSubmitted ? 'alert-success' : 'alert-info';
    $iconClass  = $isSubmitted ? 'bi-check-circle-fill' : 'bi-info-circle-fill';
    $verb       = $arr == 1 ? 'is currently' : ($arr == 2 ? 'was saved as a' : 'was'); ?>
    <div class="alert <?= $alertClass ?> d-flex align-items-center mt-3 mb-2" role="alert">
        <i class="bi <?= $iconClass ?> me-2"></i>
        <div>
            This evaluation <?= $verb ?>
            <strong><?= htmlspecialchars($highestStatusFlag->getName()) ?></strong>
            <?php if ($highestStatusFlag->getDateCreated() && $arr != 1): ?>
                on <?= htmlspecialchars(date('F j, Y \a\t g:i A', strtotime($highestStatusFlag->getDateCreated()))) ?>
            <?php endif; ?>
        </div>
    </div>
<?php }


/* =========================================================================
 *  FORM SUBMISSION HANDLER (POST)
 *
 *  When the reviewer clicks "Save" or "Submit", this block:
 *    1. Reads the posted evaluation ID, answers (radio selections), and
 *       free-text comments from the form.
 *    2. Sets the evaluation status flag:
 *         - "save"   → status 2 (Draft)
 *         - "submit" → status 3 (Submitted)
 *    3. Loads the rubric template attached to the evaluation so we can
 *       iterate over every rubric item (even ones the reviewer may not
 *       have answered — those will store NULL).
 *    4. For each rubric item:
 *         a. Looks up any existing EvaluationRubricItem row for this
 *            evaluation + rubric-item pair.
 *         b. If a row already exists → updates its option selection and
 *            comments, then persists via setEvaluationRubricItem().
 *         c. If no row exists → creates a new EvaluationRubricItem,
 *            populates it, and persists via insertEvaluationRubricItem().
 *    5. Redirects (PRG pattern) back to the same evaluation page so the
 *       reviewer sees fresh data and a browser-refresh won't re-post.
 * ========================================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isViewMode) {

    // Pull submitted data from the form
    $evaluationId = $_POST['evaluationId'] ?? '';
    $answers      = $_POST['answers']      ?? [];   // keyed by rubric-item ID → selected option ID
    $comments     = $_POST['comments']     ?? [];   // keyed by rubric-item ID → comment text

    $logger->info(json_encode($_POST));
    $updated = 0; // counter for successfully saved items

    if (!empty($evaluationId)) {

        /* --- Set evaluation status flag based on button clicked --- */
        if (isset($_POST['action'])) {
            if ($_POST['action'] === 'submit') {
                // Mark evaluation as "Submitted" (status flag 3)
                $evaluationsDao->setStatusFlagForEvaluation($evaluationId, 3);
            } else if ($_POST['action'] === 'save') {
                // Mark evaluation as "Draft" (status flag 2)
                $evaluationsDao->setStatusFlagForEvaluation($evaluationId, 2);
            }
        }

        /* --- Load the rubric template so we iterate every item --- */
        $postedRubric = $evaluationsDao->getRubricFromEvaluationId($evaluationId);

        if ($postedRubric && !empty($postedRubric->items)) {
            foreach ($postedRubric->items as $item) {
                $rubricItemId = $item->getId();

                // Get the posted answer/comment for this item; null if not present
                $value   = array_key_exists($rubricItemId, $answers)  ? $answers[$rubricItemId]  : null;
                $comment = array_key_exists($rubricItemId, $comments) ? $comments[$rubricItemId] : null;

                // Check whether a saved row already exists for this evaluation + rubric item
                $evalItem = $evaluationsDao->getEvaluationRubricItemByEvalAndRubricItem($evaluationId, $rubricItemId);

                if ($evalItem) {
                    /* -- UPDATE existing row -- */
                    $evalItem->setComments($comment);
                    $optionModel = new RubricItemOption($value);
                    $evalItem->setRubricItemOption($optionModel);

                    if ($evaluationsDao->setEvaluationRubricItem($evalItem)) {
                        $updated++;
                    }
                } else {
                    /* -- INSERT new row -- */
                    $evalItem = new EvaluationRubricItem();
                    $evalItem->setFkEvaluationId($evaluationId);

                    $itemModel = new RubricItem($rubricItemId);
                    $evalItem->setRubricItem($itemModel);

                    $optionModel = new RubricItemOption($value);
                    $evalItem->setRubricItemOption($optionModel);
                    $evalItem->setComments($comment);

                    if ($evaluationsDao->insertEvaluationRubricItem($evalItem)) {
                        $updated++;
                    }
                }
            }
        }
    }

    // Flash message for snackbar after redirect
    if (isset($_POST['action'])) {
        $_SESSION['flash'] = $_POST['action'] === 'submit' ? 'Responses submitted successfully!' : 'Responses saved successfully!';
    }

    // PRG redirect — prevents duplicate submissions on browser refresh
    header('Location: ?evaluationId=' . urlencode($evaluationId));
    exit;
}


/* =========================================================================
 *  LOAD SELECTED EVALUATION (GET parameter)
 * ========================================================================= */

$logger->info('User ID ' . $_SESSION['userID'] . ' has ' . count($evaluations) . ' evaluations.');

$selectedTemplate = null;
$selectedUpload = '';
$highestStatusFlag = null;

if (isset($_GET['evaluationId'])) {

    $selectedUpload = $uploadsDao->getUpload(
        $evaluationsDao->getEvaluationById($_GET['evaluationId'])->getFkUploadId()
    );

    $selectedTemplate = $evaluationsDao->getRubricFromEvaluationId($_GET['evaluationId']);

    // Load the highest status flag (includes date_created from flag_assignments)
    $highestStatusFlag = $evaluationsDao->getHighestStatusFlagByEvaluationId($_GET['evaluationId']);

    // In view mode, load student/reviewer/rubric names for the info card
    if ($isViewMode) {
        $viewEval = $evaluationsDao->getEvaluationById($_GET['evaluationId']);
        if ($viewEval) {
            $student  = $usersDao->getUser($viewEval->getFkStudentId());
            $reviewer = $usersDao->getUser($viewEval->getFkReviewerId());
            $viewStudentName  = $student  ? $student->getFullName()  : 'Unknown Student';
            $viewReviewerName = $reviewer ? $reviewer->getFullName() : 'Unknown Reviewer';
            $viewRubricName   = $selectedTemplate ? $selectedTemplate->getName() : 'Unknown Rubric';
        }
    }

    if ($logger && $selectedTemplate) {
        $logger->info('Selected Evaluation ID: ' . $_GET['evaluationId']);
        $logger->info('Selected Template Name: ' . $selectedTemplate->getName());
        $logger->info('Selected Template Items: ' . count($selectedTemplate->items));
        $logger->info('Selected upload: ' . $selectedUpload->getFilePath() . $selectedUpload->getFileName());

        // Debug: confirm item count
        if (isset($selectedTemplate->items) && !empty($selectedTemplate->items)) {
            $logger->info('Rubric Template has ' . count($selectedTemplate->items) . ' items.');
        } else {
            $logger->error('Rubric Template items array is missing or empty.');
        }
    } else {
        $logger->error('Failed to load selectedTemplate for evaluation ID: ' . $_GET['evaluationId']);
    }
}

include_once PUBLIC_FILES . '/modules/header.php';
?>

<?php if (!empty($_SESSION['flash'])): ?>
<script>document.addEventListener('DOMContentLoaded', () => snackbar(<?= json_encode($_SESSION['flash']) ?>, 'success'));</script>
<?php unset($_SESSION['flash']); endif; ?>


<!-- =====================================================================
     CSS — custom rubric-button styles
     ===================================================================== -->

<style>
.rubric-btn {
    background-color: #f8f9fa;
    color: #495057;
    border: 2px solid #e9ecef;
    transition: all 0.2s ease-in-out;
    font-size: 1.05rem;
    font-weight: 500;
    box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    cursor: pointer;
}
.rubric-btn:hover {
    background-color: #4d99e6ff;
    border-color: #4d99e6ff;
}
.btn-check:checked + .rubric-btn {
    background-color: #198754 !important; /* Bootstrap Success Green */
    color: white !important;
    border-color: #198754 !important;
    box-shadow: inset 0 3px 5px rgba(0,0,0,0.125);
}
/* View-mode overrides — scoped via .view-mode on the container */
.view-mode .rubric-btn {
    cursor: default;
    pointer-events: none;
}
.view-mode .rubric-btn:hover {
    background-color: #f8f9fa;
    border-color: #e9ecef;
}
/* Read-only comment display box (view mode) */
.readonly-comment {
    background-color: #e9ecef;
    border: 1px solid #ced4da;
    border-radius: 0.375rem;
    padding: 0.75rem;
    min-height: 60px;
    overflow-y: auto;
    color: #495057;
}
</style>


<!-- =====================================================================
     PAGE CONTENT
     ===================================================================== -->

<div class="container mt-4<?= $isViewMode ? ' view-mode' : '' ?>">

    <!-- Back button — context-aware -->
    <?php if ($isViewMode): ?>
        <div class="d-flex">
            <a href="./viewReviews.php" class="btn btn-outline-secondary mb-3">
                <i class="bi bi-arrow-left"></i> Back to View Reviews
            </a>
            
            <!-- Edit button — switches to edit mode -->
            <a href="./evaluateRubrics.php?evaluationId=<?= urlencode($_GET['evaluationId']) ?>&viewMode=0" 
                    class="btn btn-outline-primary mb-3 ms-auto">
                <i class="bi bi-pencil-fill me-1"></i> Edit Evaluation
            </a>
        </div>
    <?php else: ?>
        <a href="./reviewerAssignments.php" class="btn btn-outline-secondary mb-3">
            <i class="bi bi-arrow-left"></i> Back to Reviewer Assignments
        </a>
    <?php endif; ?>

    <!-- =================================================================
         Rubric evaluation form (shown when an evaluation is selected)
         ================================================================= -->

    <?php if ($selectedTemplate): ?>

            <?php
            // Determine if evaluation has been submitted before (arrangement >= 3)
            $isSubmitted = $highestStatusFlag && $highestStatusFlag->getArrangement() >= 3;
            ?>

            <div class="d-flex align-items-center justify-content-between">
                <h2 class="mb-0 mt-3">
                    <?= $isViewMode ? 'Viewing Evaluation' : 'Evaluating rubric' ?>: <?php echo htmlspecialchars($selectedTemplate->getName()); ?>
                </h2>

                <?php if ($selectedUpload -> getUrl() != null): ?>
                    <div class = "d-flex flex-column">

                        <h4 class = "ms-auto"><?php echo $selectedUpload->getUrl() ? "Student Upload and Website Link:" : "";?></h4>
                        <a class="fs-5 fw-semibold text-decoration-none ms-auto"
                        href="<?php echo htmlspecialchars('./uploads' . $selectedUpload->getFilePath() . $selectedUpload->getId() ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo htmlspecialchars($selectedUpload->getFileName()); ?>
                        </a>

                        <a class = "fs-6"href="<?php echo htmlspecialchars($selectedUpload->getUrl() ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo htmlspecialchars($selectedUpload->getUrl()); ?>
                        </a>
                    </div>
                <?php else: ?>
                    <div class = "d-flex flex-row mt-auto gap-3">
                        <label for = "studentUpload" class = "fs-5 fw-semibold">Student Upload:</label>
                        <a class="fs-5 fw-semibold text-decoration-none ms-auto"
                        href="<?php echo htmlspecialchars('./uploads' . $selectedUpload->getFilePath() . $selectedUpload->getId() ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo htmlspecialchars($selectedUpload->getFileName()); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php renderStatusBanner($highestStatusFlag); ?>

            <?php if ($isViewMode): ?>
                <!-- Evaluation metadata: student, reviewer, rubric -->
                <div class="card mb-4 mt-2">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <strong>Student:</strong> <?= htmlspecialchars($viewStudentName) ?>
                            </div>
                            <div class="col-md-4">
                                <strong>Reviewer:</strong> <?= htmlspecialchars($viewReviewerName) ?>
                            </div>
                            <div class="col-md-4">
                                <strong>Rubric:</strong> <?= htmlspecialchars($viewRubricName) ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>


            <!-- Doesnt render the form when in view mode, only the components so submission is impossible-->
            <?php if (!$isViewMode): ?>
            <form method="POST" action="" id="rubricAnswersForm">
                <input type="hidden" name="templateId" value="<?php echo $selectedTemplate->getId(); ?>">
                <input type="hidden" name="evaluationId" value="<?php echo htmlspecialchars($_GET['evaluationId']); ?>">
            <?php endif; ?>
                
                <!--Evaluation questions + answer box-->
                <?php $logger->info('Iterating through ' . count($selectedTemplate->items) . ' items for rendering.'); ?>
                <?php foreach ($selectedTemplate->items as $item): 
                    $options = $rubricsDao->getRubricItemOptionsByItemId($item->getId());
                    if (!$options) {
                        $logger->error('No options found for item ID: ' . $item->getId());
                    } else {
                         $logger->info('Found ' . count($options) . ' options for item ID ' . $item->getId());
                    }
                    $existingItem = $evaluationsDao->getEvaluationRubricItemByEvalAndRubricItem($_GET['evaluationId'], $item->getId());
                    $currentOptionId = $existingItem && $existingItem->getRubricItemOption() ? $existingItem->getRubricItemOption()->getId() : null;
                    $currentComment = $existingItem ? $existingItem->getComments() : '';
                    $rawId = $item->getId();
                    $name = 'answers[' . $rawId . ']';
                ?>
                    <?php renderEvaluationItem($item, $options, $currentOptionId, $currentComment, $rawId, $name, $isViewMode); ?>
                <?php endforeach; ?>

            <?php if (!$isViewMode): ?>

                <div class="mb-3">
                    <?php if (!$isSubmitted): ?>
                    <button type="submit" name="action" value="save" class="btn btn-primary">Save Responses</button>
                    <?php endif; ?>
                    <button type="submit" name="action" value="submit" class="btn btn-primary">
                        <?php echo $isSubmitted ? 'Resubmit Responses' : 'Submit Responses'; ?>
                    </button>
                </div>
            </form>

            <?php endif; ?>

    <?php else: ?>
            <!-- No evaluation selected message -->
            <div class="alert alert-warning d-flex align-items-center mt-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <div>No evaluation selected. Please select an evaluation from the <a href="./reviewerAssignments.php">Reviewer Assignments</a> page.</div>
            </div>

    <?php endif; ?>
                

<?php
include_once PUBLIC_FILES . '/modules/footer.php';
?>
</div>


<!-- =====================================================================
     JavaScript — CKEditor initialisation & form-sync
     ===================================================================== -->

<script>
    // Map of textarea elements → CKEditor instances
    let answerEditors = new Map();

    /**
     * Create a CKEditor instance for the given textarea (if one doesn't
     * already exist). Returns a Promise that resolves with the editor.
     */
    function createEditorForAnswer(textarea) {
        if (answerEditors.has(textarea)) return Promise.resolve(answerEditors.get(textarea));

        // Prevent HTML5 validation from silently failing when it tries to focus an obscured textarea.
        textarea.removeAttribute('required');

        return ClassicEditor.create(textarea, {
            toolbar: ['bold', 'italic', 'bulletedList', 'numberedList', 'undo', 'redo'],
            placeholder: textarea.getAttribute('placeholder') || ''
        })
        .then(editor => {
            answerEditors.set(textarea, editor);
            editor.ui.view.editable.element.style.minHeight = '200px';
            editor.ui.view.editable.element.style.overflowY = 'auto';

            // Continuously sync data into the hidden textarea 
            editor.model.document.on('change:data', () => {
                textarea.value = editor.getData();
            });

            return editor;
        })
        .catch(err => console.error('CKEditor init error:', err));
    }

    /** Initialise CKEditor on every comment textarea (skipped in view mode). */
    function initializeAnswerEditors() {
        <?php if ($isViewMode): ?>
        // View mode — no textareas to initialise
        return;
        <?php endif; ?>
        /*
        document.querySelectorAll('textarea.item-comments').forEach(textarea => {
            createEditorForAnswer(textarea);
        });
        */
        //Removed Wysivig for comments;
    }

    // Run on page load
    window.addEventListener('DOMContentLoaded', initializeAnswerEditors);

    // Sync CKEditor data back into textareas before submitting the form
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('rubricAnswersForm');
        if (!form) return;

        form.addEventListener('submit', function(e) {
            // Sync CKEditor data back to textareas
            answerEditors.forEach((editor, textarea) => {
                try {
                    textarea.value = editor.getData();
                }
                catch (err) { 
                    console.warn('Error syncing editor', err); 
                }
            });

            // Immediate feedback while POST is in flight
            const action = e.submitter?.value;
            snackbar(action === 'submit' ? 'Submitting…' : 'Saving…', 'info');
        });
    });
</script>