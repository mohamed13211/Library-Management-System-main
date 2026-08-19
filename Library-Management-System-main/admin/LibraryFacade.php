<?php

/**
 * ============================================================
 *  LibraryFacade.php
 *  Design Pattern : Facade
 *  Responsibility : Hide all database & file-upload complexity
 *                   behind one simple method (addNewBook).
 * ============================================================
 */
class LibraryFacade
{
    /** @var mysqli */
    private $conn;

    /**
     * Constructor – inject the existing mysqli connection.
     *
     * @param mysqli $conn
     */
    public function __construct($conn)
    {
        $this->conn = $conn;
    }

    // ------------------------------------------------------------------ //
    //  PUBLIC FACADE METHOD                                                //
    // ------------------------------------------------------------------ //

    /**
     * Add a new book to the library.
     *
     * Accepts the raw $_POST and $_FILES superglobals (or any equivalent
     * associative arrays) so the caller (addbook.php) stays thin.
     *
     * @param  array  $postData   Equivalent of $_POST
     * @param  array  $filesData  Equivalent of $_FILES  (may be empty [])
     * @return array  ['success' => bool, 'message' => string]
     */
    public function addNewBook(array $postData, array $filesData = []): array
    {
        // ── 1. Sanitise text inputs ──────────────────────────────────────
        $title  = mysqli_real_escape_string($this->conn, $postData['title']  ?? '');
        $author = mysqli_real_escape_string($this->conn, $postData['author'] ?? '');

        if ($title === '' || $author === '') {
            return ['success' => false, 'message' => 'Title and Author are required.'];
        }

        // ── 2. Determine book type ───────────────────────────────────────
        $is_online = isset($postData['is_online']) ? (int) $postData['is_online'] : 0;
        $price     = isset($postData['price'])     ? (float) $postData['price']   : 0.00;

        if ($is_online === 1) {
            $availability = 1;
            $status       = 'Digital';
        } else {
            $availability = mysqli_real_escape_string(
                $this->conn,
                $postData['availability'] ?? '0'
            );
            $status = mysqli_real_escape_string(
                $this->conn,
                $postData['status'] ?? 'New'
            );
        }

        // ── 3. Handle file upload (PDF) ──────────────────────────────────
        $file_path = $this->handleFileUpload($is_online, $filesData);

        if ($file_path === false) {
            // handleFileUpload returns false on a hard error
            return [
                'success' => false,
                'message' => 'File upload failed. Only PDF files are allowed and folder must be writable.',
            ];
        }

        // ── 4. Build & execute INSERT ────────────────────────────────────
        $file_path_sql = ($file_path !== null)
            ? "'" . mysqli_real_escape_string($this->conn, $file_path) . "'"
            : 'NULL';

        $sql = "INSERT INTO book (Title, Author, Availability, status, is_online, file_path, price)
                VALUES (
                    '$title',
                    '$author',
                    '$availability',
                    '$status',
                    $is_online,
                    $file_path_sql,
                    $price
                )";

        if ($this->conn->query($sql)) {
            return ['success' => true, 'message' => 'New Book has been added successfully! ✅'];
        }

        return ['success' => false, 'message' => 'DB Error: ' . $this->conn->error];
    }

    // ------------------------------------------------------------------ //
    //  PRIVATE HELPERS                                                     //
    // ------------------------------------------------------------------ //

    /**
     * Upload the PDF file and return its relative path,
     * NULL if no file was supplied, or FALSE on error.
     *
     * @param  int   $is_online
     * @param  array $filesData
     * @return string|null|false
     */
    private function handleFileUpload(int $is_online, array $filesData)
    {
        // Not a digital book → no file needed
        if ($is_online !== 1) {
            return null;
        }

        // Digital book but no file sent
        if (empty($filesData['book_file']) || $filesData['book_file']['error'] !== 0) {
            return null;
        }

        $target_dir = "../uploads/books/";

        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $clean_name  = preg_replace("/[^a-zA-Z0-9.-]/", "_", basename($filesData['book_file']['name']));
        $file_name   = time() . '_' . $clean_name;
        $target_file = $target_dir . $file_name;
        $file_ext    = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

        if ($file_ext !== 'pdf') {
            return false; // wrong type → signal hard error
        }

        if (!move_uploaded_file($filesData['book_file']['tmp_name'], $target_file)) {
            return false; // move failed
        }

        return "uploads/books/" . $file_name;
    }
}
