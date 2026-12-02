<?php
if (!isset($_GET['p']) || $_GET['p'] != 'pdf' || !isset($_GET['f']) || !isset($_GET['n'])) { return; };

require_once __DIR__ . '/pdf_functions.php';

// only a PDF created in this session (the name is checked: never a path)
if (!is_string($_GET['n']) || !plugin_pdf_owned($_GET['f'], $_SESSION)) {
    http_response_code(404);
    exit('File not found.');
}
$filePath = __DIR__ . '/tmp/' . $_GET['f'];
if (!file_exists($filePath)) {
    http_response_code(404); // Not Found
    exit('File not found.');
}



// Get the file's MIME type (important for browsers)
$mimeType = mime_content_type($filePath);
if ($mimeType === false) {
    $mimeType = 'application/octet-stream'; // Default if MIME type can't be determined
}

// Set headers for file download
header('Content-Type: ' . $mimeType);
// download name without quotes, slashes or line breaks
$downloadName = preg_replace('#["/\\\\\r\n]#', '', $_GET['n']);
header('Content-Disposition: attachment; filename="' . $downloadName . '.pdf"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private'); // Optional: for better caching control

// Send the file content
readfile($filePath);

// delete file in tmp:
unlink($filePath);

exit; // Important: stop further script execution