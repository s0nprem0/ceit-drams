<?php
declare(strict_types=1);

namespace App\Controllers\Api;

final class RequestController
{
    /** @var array<string, string> */
    private const ALLOWED_FILES = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    private const MAX_FILE_SIZE = 5 * 1024 * 1024;

    public function store(): void
    {
        $user = auth_user();
        if (($user['role'] ?? '') === 'admin') {
            apiJson(403, ['ok' => false, 'error' => 'Admins cannot submit document requests.']);
        }

        $body = apiBody();
        $documentName = trim((string) ($_POST['document'] ?? $body['document'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? $body['purpose'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? $body['notes'] ?? ''));

        $documents = require APP_PATH . '/data/documents.php';
        $selected = null;

        foreach ($documents as $document) {
            if ($document['name'] === $documentName) {
                $selected = $document;
                break;
            }
        }

        if ($selected === null || $purpose === '') {
            apiJson(400, ['ok' => false, 'error' => 'Please choose a document and enter the purpose.']);
        }

        $db = db();
        $db->beginTransaction();
        $today = date('Ymd');
        $seqStmt = $db->prepare(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(id, '-', -1) AS UNSIGNED)), 0) + 1
             FROM document_requests WHERE id LIKE :prefix FOR UPDATE"
        );
        $seqStmt->execute([':prefix' => 'DR-' . $today . '-%']);
        $seq = (int) $seqStmt->fetchColumn();

        $id = 'DR-' . $today . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        $attachment = [];
        if (!empty($_FILES['attachment'])) {
            $attachment = $this->handleAttachment();
        }

        store_request(array_merge([
            'id'       => $id,
            'user_id'  => $user['id'],
            'document' => $selected['name'],
            'category' => $selected['category'],
            'type'     => $selected['type'],
            'status'   => 'pending',
            'purpose'  => $purpose,
            'notes'    => $notes,
        ], $attachment));
        $db->commit();

        apiJson(201, [
            'ok' => true,
            'message' => 'Request submitted.',
            'request' => find_request($id),
        ]);
    }

    public function index(): void
    {
        $user = auth_user();
        if (($user['role'] ?? '') === 'admin') {
            apiJson(200, ['ok' => true, 'requests' => queue_requests()]);
            return;
        }

        // Students see their own requests only (filter by user_id).
        $all = queue_requests();
        $mine = array_values(array_filter($all, static function (array $r) use ($user): bool {
            return (int) ($r['user_id'] ?? 0) === (int) ($user['id'] ?? -1);
        }));
        apiJson(200, ['ok' => true, 'requests' => $mine]);
    }

    public function show(): void
    {
        $body = apiBody();
        $id = (string) ($_GET['id'] ?? $body['id'] ?? '');

        if ($id === '') {
            apiJson(400, ['ok' => false, 'error' => 'Request id is required.']);
        }

        $request = find_request($id);

        if ($request === null) {
            apiJson(404, ['ok' => false, 'error' => 'Request not found.']);
        }

        $user = auth_user();
        $isAdmin = ($user['role'] ?? '') === 'admin';
        $isOwner = (int) ($request['user_id'] ?? 0) === (int) ($user['id'] ?? -1);
        if (!$isAdmin && !$isOwner) {
            apiJson(403, ['ok' => false, 'error' => 'Forbidden.']);
        }

        apiJson(200, ['ok' => true, 'request' => $request]);
    }

    /**
     * Validate and move the optional upload. Returns metadata for the request.
     *
     * @return array<string, string|int>
     */
    private function handleAttachment(): array
    {
        $file = $_FILES['attachment'];
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error === UPLOAD_ERR_NO_FILE) {
            return [];
        }

        if ($error !== UPLOAD_ERR_OK) {
            apiJson(400, ['ok' => false, 'error' => 'The file could not be uploaded. Please try again.']);
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
            apiJson(400, ['ok' => false, 'error' => 'Please upload a file smaller than 5 MB.']);
        }

        $original = basename((string) ($file['name'] ?? 'attachment'));
        $original = preg_replace('/[^A-Za-z0-9._-]+/', '_', $original) ?: 'attachment';
        $extension = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));

        if (!isset(self::ALLOWED_FILES[$extension])) {
            apiJson(400, ['ok' => false, 'error' => 'Allowed file types: PDF, DOC, DOCX, PNG, JPG, or JPEG.']);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $detected = null;

        if ($tmpName !== '' && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_file($finfo, $tmpName);
                finfo_close($finfo);
            }
        }

        $allowedMimes = [self::ALLOWED_FILES[$extension], 'application/octet-stream'];
        if ($extension === 'docx') {
            $allowedMimes[] = 'application/zip';
        }

        if ($detected !== null && !in_array($detected, $allowedMimes, true)) {
            apiJson(400, ['ok' => false, 'error' => 'The uploaded file does not match its extension.']);
        }

        $stored = bin2hex(random_bytes(8)) . '.' . $extension;
        $directory = BASE_PATH . '/storage/uploads';

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if (!move_uploaded_file($tmpName, $directory . '/' . $stored)) {
            apiJson(500, ['ok' => false, 'error' => 'The file could not be saved. Please try again.']);
        }

        return [
            'attachment_name' => $original,
            'attachment_path' => $stored,
            'attachment_type' => self::ALLOWED_FILES[$extension],
            'attachment_size' => $size,
        ];
    }
}
