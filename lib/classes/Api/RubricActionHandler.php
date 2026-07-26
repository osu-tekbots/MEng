<?php
namespace Api;

use DataAccess\RubricsDao;
use DataAccess\EvaluationsDao;

/**
 * Defines the logic for how to handle AJAX requests made to modify rubric information.
 */
class RubricActionHandler extends ActionHandler {

    /** @var \DataAccess\RubricsDao */
    private $rubricsDao;

    /** @var \DataAccess\EvaluationsDao */
    private $evaluationsDao;

    /**
     * Constructs a new instance of the action handler for requests on rubric resources.
     *
     * @param \DataAccess\DatabaseConnection $dbConn the database connection
     * @param \Util\Logger $logger the logger to use for logging information about actions
     */
    public function __construct($dbConn, $logger) {
        parent::__construct($logger);
        $this->rubricsDao = new RubricsDao($dbConn, $logger);
        $this->evaluationsDao = new EvaluationsDao($dbConn, $logger);
    }

    /**
     * Deletes a rubric and all of its child items/options.
     * Refuses to delete rubrics that are currently in use by an evaluation.
     *
     * @return void
     */
    public function handleDeleteRubric() {
        $rubricId = $this->getFromBody('rubricId');

        // Safety check: prevent deleting rubrics that are in use
        if ($this->evaluationsDao->isRubricInUse($rubricId)) {
            $this->respond(new Response(
                Response::BAD_REQUEST,
                'Cannot delete a rubric that is currently in use by an evaluation.'
            ));
            return;
        }

        $ok = $this->rubricsDao->deleteRubric($rubricId);
        if ($ok) {
            $this->respond(new Response(
                Response::OK,
                'Rubric deleted successfully.'
            ));
        } else {
            $this->respond(new Response(
                Response::INTERNAL_SERVER_ERROR,
                'Failed to delete rubric.'
            ));
        }
    }

    /**
     * Handles the HTTP request on the API resource.
     * 
     * Invokes the correct action based on the `action` parameter value in the request body.
     *
     * @return void
     */
    public function handleRequest() {
        // Make sure the action parameter exists
        $this->requireParam('action');

        // Call the correct handler based on the action
        switch ($this->requestBody['action']) {

            case 'deleteRubric':
                $this->handleDeleteRubric();
                break;

            default:
                $this->respond(new Response(Response::BAD_REQUEST, 'Invalid action on rubric resource'));
        }
    }
}
