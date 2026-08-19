<?php
/**
 * =============================================================
 *  test_unit.php
 *  Unit Test for LibraryFacade::addNewBook()
 *
 *  Run from CLI : php test_unit.php
 *  Run in browser: open test_unit.php directly
 *
 *  Strategy: Use a MySQLi stub (mock object) so the test runs
 *  without a real database – pure logic is what we verify here.
 * =============================================================
 */

// ── Load the class under test ─────────────────────────────────
require_once __DIR__ . '/LibraryFacade.php';

// ── Tiny helper ───────────────────────────────────────────────
$passed = 0;
$failed = 0;

function assert_test(string $testName, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        echo "  PASSED ✅  $testName\n";
        $passed++;
    } else {
        echo "  FAILED ❌  $testName\n";
        $failed++;
    }
}

// =============================================================
//  MOCK OBJECTS  (simulate mysqli without a real DB)
// =============================================================

/**
 * MockMysqli  –  mimics the mysqli methods used by LibraryFacade.
 */
class MockMysqli
{
    /** Controls whether query() pretends to succeed */
    public bool $queryWillSucceed = true;

    /** Stores the last SQL string passed to query() */
    public string $lastQuery = '';

    /** Mimics mysqli::real_escape_string (no real DB needed) */
    public function real_escape_string(string $value): string
    {
        // Replicate the most common escape sequences
        return str_replace(
            ["\\", "'", '"', "\0", "\n", "\r", "\x1a"],
            ["\\\\", "\\'", '\\"', "\\0", "\\n", "\\r", "\\Z"],
            $value
        );
    }

    /** Mimics mysqli::query() */
    public function query(string $sql): bool
    {
        $this->lastQuery = $sql;
        return $this->queryWillSucceed;
    }

    /** Required so LibraryFacade can read $this->conn->error */
    public string $error = 'Simulated DB error';
}

// =============================================================
//  BOOTSTRAP – make mysqli_real_escape_string use the mock
// =============================================================

/**
 * Because LibraryFacade calls the procedural mysqli_real_escape_string()
 * we override it in this test file's namespace so it delegates to the mock.
 * (Works when test file is in the global namespace.)
 */
function mysqli_real_escape_string($conn, string $value): string
{
    return $conn->real_escape_string($value);
}

// =============================================================
//  TEST SUITE
// =============================================================
echo "\n";
echo "╔══════════════════════════════════════════════════════╗\n";
echo "║        Unit Test – LibraryFacade::addNewBook         ║\n";
echo "╚══════════════════════════════════════════════════════╝\n\n";

// ── TEST 1 ────────────────────────────────────────────────────
echo "▶  Test 1 : Add Physical Book – success\n";
$mockConn = new MockMysqli();
$facade   = new LibraryFacade($mockConn);

$postData = [
    'title'        => 'Clean Code',
    'author'       => 'Robert C. Martin',
    'is_online'    => '0',
    'availability' => '5',
    'status'       => 'New',
];

$result = $facade->addNewBook($postData, []);

assert_test('Returns success = true',           $result['success'] === true);
assert_test('Success message contains ✅',      str_contains($result['message'], '✅'));
assert_test('SQL contains the book title',      str_contains($mockConn->lastQuery, 'Clean Code'));
assert_test('SQL contains the author name',     str_contains($mockConn->lastQuery, 'Robert C. Martin'));
assert_test('SQL contains INSERT INTO book',    str_contains($mockConn->lastQuery, 'INSERT INTO book'));

// ── TEST 2 ────────────────────────────────────────────────────
echo "\n▶  Test 2 : Add Digital Book (no file uploaded) – success\n";
$mockConn2 = new MockMysqli();
$facade2   = new LibraryFacade($mockConn2);

$postData2 = [
    'title'     => 'Design Patterns',
    'author'    => 'Gang of Four',
    'is_online' => '1',
    'price'     => '9.99',
];

$result2 = $facade2->addNewBook($postData2, []);

assert_test('Digital book returns success = true',       $result2['success'] === true);
assert_test('SQL sets is_online to 1',                   str_contains($mockConn2->lastQuery, ', 1,') || str_contains($mockConn2->lastQuery, ' 1,'));
assert_test('SQL sets status to Digital',                str_contains($mockConn2->lastQuery, 'Digital'));
assert_test('SQL sets file_path to NULL (no file)',      str_contains($mockConn2->lastQuery, 'NULL'));

// ── TEST 3 ────────────────────────────────────────────────────
echo "\n▶  Test 3 : Missing title → should fail validation\n";
$mockConn3 = new MockMysqli();
$facade3   = new LibraryFacade($mockConn3);

$postData3 = [
    'title'     => '',        // ← intentionally empty
    'author'    => 'Someone',
    'is_online' => '0',
    'availability' => '1',
    'status'       => 'New',
];

$result3 = $facade3->addNewBook($postData3, []);

assert_test('Empty title returns success = false',  $result3['success'] === false);
assert_test('Error message mentions Title',         str_contains($result3['message'], 'Title'));

// ── TEST 4 ────────────────────────────────────────────────────
echo "\n▶  Test 4 : DB query fails → should return failure\n";
$mockConn4 = new MockMysqli();
$mockConn4->queryWillSucceed = false;   // simulate DB error
$facade4 = new LibraryFacade($mockConn4);

$postData4 = [
    'title'        => 'Refactoring',
    'author'       => 'Martin Fowler',
    'is_online'    => '0',
    'availability' => '3',
    'status'       => 'New',
];

$result4 = $facade4->addNewBook($postData4, []);

assert_test('DB failure returns success = false',   $result4['success'] === false);
assert_test('Error message mentions DB Error',      str_contains($result4['message'], 'DB Error'));

// ── TEST 5 ────────────────────────────────────────────────────
echo "\n▶  Test 5 : SQL Injection attempt is escaped\n";
$mockConn5 = new MockMysqli();
$facade5   = new LibraryFacade($mockConn5);

$postData5 = [
    'title'        => "Evil'; DROP TABLE book; --",
    'author'       => 'Hacker',
    'is_online'    => '0',
    'availability' => '1',
    'status'       => 'New',
];

$result5 = $facade5->addNewBook($postData5, []);

// Proper escaping converts the single-quote to \' (backslash + quote).
// We verify the SQL contains the ESCAPED form, meaning the injection was neutralised.
assert_test(
    'SQL injection neutralised – quote is backslash-escaped',
    str_contains($mockConn5->lastQuery, "\\'; DROP TABLE")
);
assert_test('Operation still succeeds after escaping', $result5['success'] === true);

// =============================================================
//  SUMMARY
// =============================================================
$total = $passed + $failed;
echo "\n";
echo "══════════════════════════════════════════════════════\n";
echo "  Results : $passed / $total tests PASSED\n";
if ($failed === 0) {
    echo "  Overall : ALL TESTS PASSED ✅\n";
} else {
    echo "  Overall : $failed TEST(S) FAILED ❌ — please review above.\n";
}
echo "══════════════════════════════════════════════════════\n\n";
