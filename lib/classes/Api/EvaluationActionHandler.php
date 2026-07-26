<?php
namespace Api;

use DataAccess\EvaluationsDao;
use DataAccess\RubricsDao;
use DataAccess\UploadsDao;
use DataAccess\UsersDao;
use Model\Evaluation;
use Api\Response; 

class EvaluationActionHandler extends ActionHandler {

    /** @var \DataAccess\EvaluationsDao */
    private $evaluationsDao;

    /** @var \DataAccess\RubricsDao */
    private $rubricsDao;

    /** @var \DataAccess\UploadsDao */
    private $uploadsDao;

    /** @var \DataAccess\UsersDao */
    private $usersDao;

    public function __construct($dbConn, $logger) {
        parent::__construct($logger);
        $this->evaluationsDao = new EvaluationsDao($dbConn);
        $this->rubricsDao = new RubricsDao($dbConn);
        $this->uploadsDao = new UploadsDao($dbConn);
        $this->usersDao = new UsersDao($dbConn);  
    }

    public function handleAssignEvaluations() {
        $uploadIds = $this->getFromBody('uploadIds');
        $reviewerIds = $this->getFromBody('reviewerIds');
        $rubricId = $this->getFromBody('rubricId');

        if (empty($uploadIds) || !is_array($uploadIds)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Invalid or missing upload IDs.'));
            return;
        }
        if (empty($reviewerIds) || !is_array($reviewerIds)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Invalid or missing reviewer IDs.'));
            return;
        }
        if (empty($rubricId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing rubric ID.'));
            return;
        }

        $count = 0;
        $errors = [];

        foreach ($uploadIds as $uploadId) {
            try {
                $studentId = $this->uploadsDao->getStudentIdForUpload($uploadId);
            } catch (\Exception $e) {
                $errors[] = "Error fetching student for upload $uploadId: " . $e->getMessage();
                continue; 
            }
            
            if (!$studentId) {
                $errors[] = "Upload ID $uploadId: Student ID not found.";
                continue; 
            }

            foreach ($reviewerIds as $reviewerId) {
                try {
                    $newEval = $this->evaluationsDao->createEvaluation($studentId, $reviewerId, $uploadId, $rubricId);
                    if ($newEval) {
                        $count++;
                    } else {
                        $errors[] = "Could not create evaluation (Student: $studentId, Reviewer: $reviewerId).";
                    }
                } catch (\Exception $e) {
                    $errors[] = "DB Error (Student: $studentId, Reviewer: $reviewerId): " . $e->getMessage();
                }
            }
        }

        if ($count > 0 && empty($errors)) {
            $this->respond(new Response(Response::OK, "Successfully created $count evaluations."));
        } elseif ($count > 0 && !empty($errors)) {
            $this->respond(new Response(Response::OK, "Created $count evaluations with errors: " . json_encode($errors)));
        } else {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, "Failed. Errors: " . json_encode($errors)));
        }
    }

    public function handleGetEvaluationData() {
        $evaluationId = $this->getFromBody('evaluationId');

        if (empty($evaluationId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing evaluation ID.'));
            return;
        }

        try {
            $evaluationData = $this->evaluationsDao->getEvaluationDataForExport($evaluationId);
            $this->respond(new Response(Response::OK, $evaluationData));
        } catch (\Exception $e) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Error fetching evaluation data: ' . $e->getMessage()));
        }
    }


    public function handleGetEvaluationInfo() {
        $evaluationId = $this->getFromBody('evaluationId');

        if (empty($evaluationId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing evaluation ID.'));
            return;
        }
        try {
            $evaluation = $this->evaluationsDao->getEvaluationById($evaluationId);
            $rubric = $this -> rubricsDao -> getRubricById($evaluation->getFkRubricId());
            $student = $this-> usersDao->getUser($evaluation->getFkStudentId());
            $reviewer = $this->usersDao->getUser($evaluation->getFkReviewerId());
            
            $evaluationInfo = [
                'rubricName' => $rubric->getName(),
                'studentName' => $student->getFullName(),
                'studentOnid' => $student->getOnid(),
                'reviewerName' => $reviewer->getFullName()
            ]; 

            $this->respond(new Response(Response::OK, $evaluationInfo));
        } catch (\Exception $e) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Error fetching evaluation info: ' . $e->getMessage()));
        }
    }

    public function handleGetRubricsUsedInEvaluations() {
        try {
            $rubrics = $this->evaluationsDao->getRubricsUsedInEvaluations();
            $this->respond(new Response(Response::OK, $rubrics));
        } catch (\Exception $e) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Error fetching rubrics: ' . $e->getMessage()));
        }
    }

    public function handleGetBulkExportData() {
        $rubricId = $this->getFromBody('rubricId');
        $timeRange = $this->getFromBody('timeRange');

        if (empty($rubricId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing rubric ID.'));
            return;
        }

        // Compute the since date based on the time range
        $sinceDate = null;
        if ($timeRange && $timeRange !== 'all') {
            $now = new \DateTime();
            switch ($timeRange) {
                case '1week':
                    $now->modify('-1 week');
                    break;
                case '1month':
                    $now->modify('-1 month');
                    break;
                case '3months':
                    $now->modify('-3 months');
                    break;
                case '6months':
                    $now->modify('-6 months');
                    break;
                case '1year':
                    $now->modify('-1 year');
                    break;
            }
            $sinceDate = $now->format('Y-m-d H:i:s');
        }

        try {
            $data = $this->evaluationsDao->getBulkEvaluationDataForExport($rubricId, $sinceDate);
            $this->respond(new Response(Response::OK, $data));
        } catch (\Exception $e) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Error fetching bulk export data: ' . $e->getMessage()));
        }
    }

    public function handleDeleteEvaluation() {
        $evaluationId = $this->getFromBody('evaluationId');

        $this->logger->info("EvaluationActionHandler: Received request to delete evaluation ID $evaluationId");

        if (empty($evaluationId)) {
            $this->logger->warn("EvaluationActionHandler: Missing evaluation ID in delete request.");
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing evaluation ID.'));
            return;
        }

        try {
            $success = $this->evaluationsDao->deleteEvaluation($evaluationId);
            if ($success) {
                $this->logger->info("EvaluationActionHandler: Successfully deleted evaluation ID $evaluationId");
                $this->respond(new Response(Response::OK, 'Evaluation deleted successfully.'));
            } else {
                $this->logger->error("EvaluationActionHandler: Failed to delete evaluation ID $evaluationId in DAO.");
                $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to delete evaluation.'));
            }
        } catch (\Exception $e) {
            $this->logger->error("EvaluationActionHandler: Exception while deleting evaluation ID $evaluationId - " . $e->getMessage());
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Error deleting evaluation: ' . $e->getMessage()));
        }
    }

    public function handleRequest() {
        if(!isset($this->requestBody['action'])){
             $this->respond(new Response(Response::BAD_REQUEST, 'Missing action parameter'));
             return;
        }

        switch ($this->requestBody['action']) {
            case 'assignEvaluations':
                $this->handleAssignEvaluations();
                break;

            case 'getEvaluationData':
                $this -> handleGetEvaluationData();
                break;

            case 'getEvaluationInfo':
                $this -> handleGetEvaluationInfo();
                break;

            case 'getRubricsUsedInEvaluations':
                $this->handleGetRubricsUsedInEvaluations();
                break;

            case 'getBulkExportData':
                $this->handleGetBulkExportData();
                break;

            case 'deleteEvaluation':
                $this->handleDeleteEvaluation();
                break;

            default:
                $this->respond(new Response(Response::BAD_REQUEST, 'Invalid action on evaluation resource'));
        }
    }
}