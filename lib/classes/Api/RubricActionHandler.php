<?php
namespace Api;

use DataAccess\RubricsDao;

/**
 * Defines the logic for how to handle AJAX requests made to modify rubric information.
 */
class RubricActionHandler extends ActionHandler {

    /** @var \DataAccess\RubricsDao */
    private $rubricsDao;

    /**
     * Constructs a new instance of the action handler for requests on rubric resources.
     *
     * @param \DataAccess\DatabaseConnection $dbConn the database connection
     * @param \Util\Logger $logger the logger to use for logging information about actions
     */
    public function __construct($dbConn, $logger) {
        parent::__construct($logger);
        $this->rubricsDao = new RubricsDao($dbConn, $logger);
    }

    /**
     * Deactivates a rubric so it can no longer be selected for new evaluations.
     * Rubrics that are in use may still be deactivated; existing evaluations are unaffected.
     *
     * @return void
     */
    public function handleDeactivateRubric() {
        $rubricId = $this->getFromBody('rubricId');

        $ok = $this->rubricsDao->setRubricActive($rubricId, false);
        if ($ok) {
            $this->respond(new Response(
                Response::OK,
                'Rubric deactivated successfully.'
            ));
        } else {
            $this->respond(new Response(
                Response::INTERNAL_SERVER_ERROR,
                'Failed to deactivate rubric.'
            ));
        }
    }

    /**
     * Reactivates a previously deactivated rubric.
     *
     * @return void
     */
    public function handleReactivateRubric() {
        $rubricId = $this->getFromBody('rubricId');

        $ok = $this->rubricsDao->setRubricActive($rubricId, true);
        if ($ok) {
            $this->respond(new Response(
                Response::OK,
                'Rubric reactivated successfully.'
            ));
        } else {
            $this->respond(new Response(
                Response::INTERNAL_SERVER_ERROR,
                'Failed to reactivate rubric.'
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

            case 'deactivateRubric':
                $this->handleDeactivateRubric();
                break;

            case 'reactivateRubric':
                $this->handleReactivateRubric();
                break;

            default:
                $this->respond(new Response(Response::BAD_REQUEST, 'Invalid action on rubric resource'));
        }
    }
}
