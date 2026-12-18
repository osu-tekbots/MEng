<?php
namespace Api;

use Model\Upload;
use DataAccess\UploadsDao;
use DataAccess\UsersDao;

/**
 * Defines the logic for how to handle AJAX requests made to modify upload information.
 */
class UploadActionHandler extends ActionHandler {

    /** @var \DataAccess\UploadsDao */
    private $uploadsDao;

    /** @var \DataAccess\UsersDao */
    private $usersDao;

    /** @var \Util\ConfigManager */
    private $configManager;

    public function __construct($dbConn, $configManager, $logger) {
        parent::__construct($logger);
        $this->uploadsDao = new UploadsDao($dbConn);
        $this->usersDao = new UsersDao($dbConn);
        $this->configManager = $configManager;
    }

    /**
     * Uploads user document to site
     * 
     * This function, after invocation is finished, will exit the script via the `ActionHandler\respond()` function.
     *
     * @return void
     */
    public function handleUploadDocument() {
        // Make sure we have the user ID
        $userId = isset($_POST['userId']) && !empty($_POST['userId']) ? $_POST['userId'] : null;
        if (empty($userId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include ID of user in request'));
        }

        // Make sure we have a file
        if (!isset($_FILES['userUpload'])) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include file in upload request'));
        }

        // Make sure we have the accepted types
        $acceptedTypes = isset($_POST['acceptedTypes']) && !empty($_POST['acceptedTypes']) ? $_POST['acceptedTypes'] : null;
        if (empty($acceptedTypes)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'ERROR Must include accepted types in request'));
        }

        // Make sure we have the document type
        $documentType = isset($_POST['documentType']) && !empty($_POST['documentType']) ? $_POST['documentType'] : null;
        if (empty($documentType)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include document type in request'));
        }

        //Get url if given (optional)
        $url = isset($_POST['url']) && !empty($_POST['url']) ? $_POST['url'] : null;


		$this->logger->info("File Error?: " . $_FILES['userUpload']['error']);
        $this->logger->info("Max File Size?: " . ini_get('upload_max_filesize'));
        $this->logger->info("Max Post Size?: " . ini_get('post_max_size'));
        // Get the information we need
        $fileName = $_FILES['userUpload']['name'];
        $fileSize = $_FILES['userUpload']['size'];
        $fileTmpName  = $_FILES['userUpload']['tmp_name'];

        // Check the file size
        $fortyMb = 52428800; //Actually set to 50Mb
        //Might be a problem for large zip files?
        //Should ideally be passed in from profile page or stored in a ini file
        if ($fileSize > $fortyMb) {
            $this->respond(new Response(Response::BAD_REQUEST, 'File size must be smaller than 40MB'));
        }

        // Check the mime type
        $mime = mime_content_type($fileTmpName);
        if (!in_array($mime, explode(",", $acceptedTypes))) {
            $this->respond(new Response(Response::BAD_REQUEST, 'ERROR: Please upload a valid file type.'));
        }

        // Construct the path
        $basePath = $this->configManager->get('server.upload_file_path');
        $targetDir = "$basePath/$userId/$documentType";
        $filepath = $targetDir . "/";

        // Check if directory exists; if not, create it
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0777, true)) {
                $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to create upload directory'));
            }
        }

        $upload = new Upload();
        $upload->setFkUserId($userId)
            ->setFilePath("/" . $userId . "/" . $documentType . "/")
            ->setFileName($fileName)
            ->setDateUploaded(date('Y-m-d H:i:s'))
            ->setUrl($url);

        $ok = $this->uploadsDao->addNewUpload($upload);
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to create document database object'));
        }

        $ok = $this->uploadsDao->assignUploadFlag($upload->getId(), $documentType);
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to assign flag to document database object'));
        }

        $ok = move_uploaded_file($fileTmpName, $filepath . $upload->getId() );
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to upload document'));
        }

        $this->respond(new Response(
            Response::OK,
            'Successfully uploaded document'
        ));
    }

    /**
     * Updates a user document on the site
     * 
     * This function, after invocation is finished, will exit the script via the `ActionHandler\respond()` function.
     *
     * @return void
     */
    public function handleUpdateDocument() {
        // Make sure we have the user ID
        $userId = isset($_POST['userId']) && !empty($_POST['userId']) ? $_POST['userId'] : null;
        if (empty($userId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include ID of user in request'));
        }

        // Make sure we have the accepted types
        $acceptedTypes = isset($_POST['acceptedTypes']) && !empty($_POST['acceptedTypes']) ? $_POST['acceptedTypes'] : null;
        if (empty($acceptedTypes)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include accepted types in request'));
        }

        // Make sure we have the document type
        $documentType = isset($_POST['documentType']) && !empty($_POST['documentType']) ? $_POST['documentType'] : null;
        if (empty($documentType)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include document type in request'));
        }

        // Make sure we have the previous upload ID
        $previousUploadId = isset($_POST['previousUploadId']) && !empty($_POST['previousUploadId']) ? $_POST['previousUploadId'] : null;
        if (empty($previousUploadId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include previous upload id in request'));
        }

        $filepath = 
            $this->configManager->get('server.upload_file_path') . 
            "/$userId" .
            "/$documentType" .
            "/";
        
        // Make sure we have a file
        if (!isset($_FILES['userUpload'])) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include file in upload request'));
        }

        // Get the information we need
        $fileName = $_FILES['userUpload']['name'];
        $fileSize = $_FILES['userUpload']['size'];
        $fileTmpName  = $_FILES['userUpload']['tmp_name'];

        // Check the file size
        $fortyMb = 52428800; //Actually set to 50Mb
        if ($fileSize > $fortyMb) {
            $this->respond(new Response(Response::BAD_REQUEST, 'File size must be smaller than 40MB'));
        }

        // Check the mime type
        $mime = mime_content_type($fileTmpName);
        if (!in_array($mime, explode(",", $acceptedTypes))) {
            $this->respond(new Response(Response::BAD_REQUEST, 'ERROR: Please upload a valid file type.'));
        }

        $previousUpload = $this->uploadsDao->getUpload($previousUploadId);
        $previousUpload->setFileName($fileName);

        // Update url if provided, otherwise keep existing value
        if (isset($_POST['url'])) {
            $previousUpload->setUrl(!empty($_POST['url']) ? $_POST['url'] : null);
        }

        $ok = $this->uploadsDao->updateUpload($previousUpload);
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to update document database object'));
        }

        $ok = move_uploaded_file($fileTmpName, $filepath . $previousUploadId);
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to update document'));
        }

        $this->respond(new Response(
            Response::OK,
            'Successfully updated document'
        ));
    }

    /**
     * Deletes a user document on the site
     * 
     * This function, after invocation is finished, will exit the script via the `ActionHandler\respond()` function.
     *
     * @return void
     */ 
    public function handleDeleteDocument() {
        // Make sure we have the user ID
        $userId = isset($_POST['userId']) && !empty($_POST['userId']) ? $_POST['userId'] : null;
        if (empty($userId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include ID of user in request'));
        }

        // Make sure we have the document type
        $documentType = isset($_POST['documentType']) && !empty($_POST['documentType']) ? $_POST['documentType'] : null;
        if (empty($documentType)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include document type in request'));
        }

        // Make sure we have the previous upload ID
        $previousUploadId = isset($_POST['previousUploadId']) && !empty($_POST['previousUploadId']) ? $_POST['previousUploadId'] : null;
        if (empty($previousUploadId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include previous upload id in request'));
        }

        $filepath = 
            $this->configManager->get('server.upload_file_path') . 
            "/$userId" .
            "/$documentType" .
            "/";
        
        $ok = unlink($filepath . $previousUploadId);

        $ok = $this->uploadsDao->deleteUpload($previousUploadId);
        if (!$ok) {
            $this->respond(new Response(Response::INTERNAL_SERVER_ERROR, 'Failed to delete document properly'));
        }

        $this->respond(new Response(
            Response::OK,
            'Successfully deleted document'
        ));
    }

    public function handleDownloadDocument() {
        // 1. Get the upload ID (Support both standard POST and JSON input)
        $uploadId = $_POST['uploadId'] ?? null;
        
        // Fallback: If $_POST is empty (often happens if JS sends Content-Type: application/json),
        // try reading the raw input stream.
        if (empty($uploadId)) {
            $input = json_decode(file_get_contents('php://input'), true);
            $uploadId = $input['uploadId'] ?? null;
        }

        if (empty($uploadId)) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Must include upload ID'));
        }

        // 2. Fetch the upload object
        $upload = $this->uploadsDao->getUpload($uploadId);
        if (!$upload) {
            $this->respond(new Response(Response::NOT_FOUND, 'File not found in database'));
        }

        // 3. Construct the physical path
        $fullPath = $this->configManager->get('server.upload_file_path') . 
                    $upload->getFilePath() . 
                    $upload->getId();

        // 4. Verify file exists
        if (!file_exists($fullPath)) {
            $this->respond(new Response(Response::NOT_FOUND, 'File not found on server'));
        }

        // 5. Read file and Encode to Base64 (The crucial change)
        // Instead of streaming the raw binary (which breaks JSON.parse), we wrap it in JSON.
        $fileContent = file_get_contents($fullPath);
        $base64Data = base64_encode($fileContent);

        // 6. Return JSON response
        // Detect the actual MIME type of the file
        $mime = mime_content_type($fullPath);

        $responseData = [
            'filename' => $upload->getFileName(),
            'mime' => $mime,
            'fileData' => $base64Data
        ];

        $this->respond(new Response(Response::OK, json_encode($responseData)));
    }

    /**
     * Handles the HTTP request on the API resource. 
     * 
     * This effectively will invoke the correct action based on the `action` parameter value in the request body. If
     * the `action` parameter is not in the body, the request will be rejected. The assumption is that the request
     * has already been authorized before this function is called.
     *
     * @return void
     */
    public function handleRequest() {
        // Make sure the action parameter exists
        if (!isset($_POST['action'])) {
            $this->respond(new Response(Response::BAD_REQUEST, 'Missing action in request body'));
        }

        // Call the correct handler based on the action
        switch ($_POST['action']) {

            case 'uploadDocument':
                $this->handleUploadDocument();
            
            case 'updateDocument':
                $this->handleUpdateDocument();
                
            case 'deleteDocument':
                $this->handleDeleteDocument();

            case 'downloadDocument':
                $this->handleDownloadDocument();

            default:
                $this->respond(new Response(Response::BAD_REQUEST, 'Invalid action on upload resource'));
        }
    }
}
