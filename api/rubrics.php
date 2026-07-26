<?php
/**
 * This is the endpoint for API requests on Rubrics. The requests are handled inside the
 * `RubricActionHandler`, but the handler and required DAOs are initialized in this file.
 * 
 * All rubric API actions require authentication.
 */
include_once '../bootstrap.php';

use Api\Response;
use Api\RubricActionHandler;

$handler = new RubricActionHandler($dbConn, $logger);

if ($isLoggedIn) {
    $handler->handleRequest();
} else {
    $handler->respond(new Response(Response::UNAUTHORIZED, 'You do not have permission to access this resource'));
}
?>
