<?php
// ================== SETUP / CONFIG ==================
date_default_timezone_set('Asia/Manila'); 
include "../../system.php";               
require_once "db.php";                   
include "flash_message.php";             

$current_page       = "transaction-new";  
$current_section    = "transaction-new";  

// ================== SESSION START ==================
if (session_status() === PHP_SESSION_NONE) {
    session_start(); 
}

$old = $_SESSION['old'] ?? [];            
unset($_SESSION['old']);

$nextCheckNumber = $_SESSION['next_checknumber'] ?? ''; 
unset($_SESSION['next_checknumber']);

$wasSave = $_SESSION['was_save'] ?? false;  
unset($_SESSION['was_save']);

$triggerClear = $_SESSION['trigger_clear'] ?? false; 
unset($_SESSION['trigger_clear']);

$promptAddMore = $_SESSION['prompt_add_more'] ?? false; 
unset($_SESSION['prompt_add_more']);


$hasFlashError   = !empty($_SESSION['flash_error']);
$hasFlashSuccess = !empty($_SESSION['flash_success']);
$reopenModal     = !empty($old) || $hasFlashError || $wasSave; 

$user_id = $_SESSION['user_id'];            
$_SESSION['token'] ??= bin2hex(random_bytes(32)); 

// Save account setup items from the Bank Advice form without leaving the page.
if ($_SERVER["REQUEST_METHOD"] === "POST" && (
    isset($_POST['btnAddPayeeInline']) ||
    isset($_POST['btnAddBankInline']) ||
    isset($_POST['btnAddFundInline']) ||
    isset($_POST['btnAddAccountInline'])
)) {
    header('Content-Type: application/json');
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF Token']);
        exit;
    }

    try {
        if (isset($_POST['btnAddPayeeInline'])) {
            $payeeName = trim($_POST['new_payee'] ?? '');
            $tinNo = trim($_POST['new_tin_no'] ?? '');
            if ($payeeName === '' || $tinNo === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Payee and TIN No are required.']);
                exit;
            }
            if (!preg_match('/^\d{3}-\d{3}-\d{3}-\d+$/', $tinNo)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'TIN No must use the format 123-456-789-XXXX.']);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO ada_payeeindividualinfo (payee, tin_no, user_id) VALUES (?, ?, ?) RETURNING payee_id");
            $stmt->execute([$payeeName, $tinNo, $user_id]);
            echo json_encode(['success' => true, 'payee_id' => $stmt->fetchColumn(), 'payee' => $payeeName]);
        } elseif (isset($_POST['btnAddBankInline'])) {
            $bankName = trim($_POST['new_bank_name'] ?? '');
            if ($bankName === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Bank Name is required.']);
                exit;
            }

            $duplicateStmt = $conn->prepare("
                SELECT 1
                FROM ada_bank
                WHERE LOWER(TRIM(bank_name)) = LOWER(?)
                LIMIT 1
            ");
            $duplicateStmt->execute([$bankName]);
            if ($duplicateStmt->fetchColumn() !== false) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'message' => 'A bank with this name already exists.'
                ]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO ada_bank (bank_name, user_id) VALUES (?, ?) RETURNING bank_id");
            $stmt->execute([$bankName, $user_id]);
            echo json_encode(['success' => true, 'bank_id' => $stmt->fetchColumn(), 'bank_name' => $bankName]);
        } elseif (isset($_POST['btnAddFundInline'])) {
            $fundName = trim($_POST['new_fund_name'] ?? '');
            if ($fundName === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Fund is required.']);
                exit;
            }

            $duplicateStmt = $conn->prepare("
                SELECT 1
                FROM ada_fund
                WHERE LOWER(TRIM(fund_name)) = LOWER(?)
                LIMIT 1
            ");
            $duplicateStmt->execute([$fundName]);
            if ($duplicateStmt->fetchColumn() !== false) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'message' => 'A fund with this name already exists.'
                ]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO ada_fund (fund_name, user_id) VALUES (?, ?) RETURNING fund_id");
            $stmt->execute([$fundName, $user_id]);
            echo json_encode(['success' => true, 'fund_id' => $stmt->fetchColumn(), 'fund_name' => $fundName]);
        } else {
            $accountNumber = trim($_POST['new_account_number'] ?? '');
            $bankId = filter_var($_POST['new_account_bank_id'] ?? '', FILTER_VALIDATE_INT);
            if ($accountNumber === '' || $bankId === false || $bankId === null || $bankId < 1) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Bank and Account Number are required.']);
                exit;
            }

            $bankStmt = $conn->prepare("SELECT bank_name FROM ada_bank WHERE bank_id = ?");
            $bankStmt->execute([$bankId]);
            $bankName = $bankStmt->fetchColumn();
            if ($bankName === false) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Select a valid bank.']);
                exit;
            }

            $duplicateStmt = $conn->prepare("
                SELECT 1
                FROM ada_bankaccountnumber
                WHERE bank_id = ? AND account_number = ?
                LIMIT 1
            ");
            $duplicateStmt->execute([$bankId, $accountNumber]);
            if ($duplicateStmt->fetchColumn() !== false) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'message' => 'This account number already exists for the selected bank.'
                ]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO ada_bankaccountnumber (account_number, bank_id, user_id) VALUES (?, ?, ?) RETURNING bankaccountnumber_id");
            $stmt->execute([$accountNumber, $bankId, $user_id]);
            echo json_encode([
                'success' => true,
                'bankaccountnumber_id' => $stmt->fetchColumn(),
                'account_number' => $accountNumber,
                'bank_id' => $bankId,
                'bank_name' => $bankName
            ]);
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Could not save the account setup item. Please try again.']);
    }
    exit;
}


if (isset($_GET['clear_search'])) {
    unset($_SESSION['search_checknumber']);
}

if (isset($_GET['checknumber'])) {
    $_SESSION['search_checknumber'] = trim($_GET['checknumber']);
}

$checknumber  = trim($_SESSION['search_checknumber'] ?? '');
$isSearching  = $checknumber !== '';
$dateFrom = isset($_POST['date_from'])
    ? trim($_POST['date_from'])
    : trim($_GET['date_from'] ?? '');
$dateTo = isset($_POST['date_to'])
    ? trim($_POST['date_to'])
    : trim($_GET['date_to'] ?? '');
$statusOptions = [
    'Pending-Encoder',
    'Returned to Encoder',
    'Forwarded for Review',
    'Pending-Reviewer',
    'Forwarded for Approval',
    'Pending-Approval',
    'Approved',
    'Disapproved',
];
$requestedStatus = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['status'] ?? '')
    : ($_GET['status'] ?? '');
$requestedStatus = is_string($requestedStatus) ? trim($requestedStatus) : '';
$statusFilter = in_array($requestedStatus, $statusOptions, true) ? $requestedStatus : '';
if (isset($_GET['clear_search'])) {
    $dateFrom = '';
    $dateTo = '';
    $statusFilter = '';
}

$filterQuery = array_filter([
    'checknumber' => $checknumber,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'status' => $statusFilter,
], static function ($value) {
    return $value !== '';
});
$redirectQS = $filterQuery ? ('?' . http_build_query($filterQuery)) : '';
$paginationUrl = static function ($targetPage) use ($checknumber, $dateFrom, $dateTo, $statusFilter) {
    $query = ['page' => $targetPage];
    if ($checknumber !== '') {
        $query['checknumber'] = $checknumber;
    }
    if ($dateFrom !== '') {
        $query['date_from'] = $dateFrom;
    }
    if ($dateTo !== '') {
        $query['date_to'] = $dateTo;
    }
    if ($statusFilter !== '') {
        $query['status'] = $statusFilter;
    }
    return '?' . http_build_query($query);
};
$printQuery = array_filter([
    'search' => $checknumber,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'status' => $statusFilter,
], static function ($value) {
    return $value !== '';
});
$printRecordsUrl = 'print-record.php' . ($printQuery ? ('?' . http_build_query($printQuery)) : '');

// ================== GENERATE BANK ADVICE NUMBER (para sa display sa modal) ==================
$stmt1 = $conn->query("SELECT generate_bankadvicenumber() AS bankadvicenumber"); 
$row = $stmt1->fetch(PDO::FETCH_ASSOC);
$bankAdviceNumber = $row['bankadvicenumber']; 

// ================== BATCH ID HANDLING ==================
// Show a preview without consuming a sequence value. A batch ID is reserved
// only when the first advice in that batch is actually saved.
if (!empty($_SESSION['active_batch_id'])) {
    $batchId = $_SESSION['active_batch_id'];
} else {
    $stmtBatch = $conn->query(
        "SELECT LPAD((last_value + CASE WHEN is_called THEN 1 ELSE 0 END)::TEXT, 5, '0') AS batchid FROM public.batchid_seq"
    );
    $batchId = $stmtBatch->fetch(PDO::FETCH_ASSOC)['batchid'];
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnSend'])) {

    // --- CSRF check ---
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $sendId = (int) ($_POST['advice_id'] ?? 0); 

    if (empty($sendId)) {
        $_SESSION['flash_error'] = "Invalid transaction.";
        header("Location: transaction-new.php{$redirectQS}");
        exit;
    }

    $statusStmt = $conn->prepare("SELECT status, check_number, bankadvicenumber FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$sendId]);
    $rowInfo = $statusStmt->fetch(PDO::FETCH_ASSOC);
    $currentStatus = $rowInfo['status'] ?? null;
    $checkNumberInfo = $rowInfo['check_number'] ?? 'N/A';
    $adviceNumberInfo = $rowInfo['bankadvicenumber'] ?? 'N/A';

    if ($currentStatus !== 'Pending-Encoder') {
        $_SESSION['flash_error'] = "This transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}) can no longer be sent because its status is already \"{$currentStatus}\".";
        header("Location: transaction-new.php{$redirectQS}");
        exit;
    }

    $sendDate = date('M d, Y g:i a');

    try {
        $conn->beginTransaction(); 

        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice SET status = ? WHERE advice_id = ?
        ");
        $updStmt->execute(['Forwarded for Review', $sendId]);

        $transmittalStmt = $conn->prepare("
            INSERT INTO ada_transmittalhistory
            (transaction, destination, remarks, transaction_date, user_id, status, advice_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $transmittalStmt->execute([
            'Send',
            'Reviewer',
            null,
            $sendDate,
            $user_id,
            'Forwarded for Review',
            $sendId,
        ]);

        $conn->commit(); 
        $_SESSION['flash_success'] = "Transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}) forwarded to Reviewer.";

    } catch (Exception $e) {
        $conn->rollBack(); 
        $_SESSION['flash_error'] = "Error sending transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}): " . $e->getMessage();
    }

    header("Location: transaction-new.php{$redirectQS}"); 
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnCancel'])) {

    // --- CSRF check ---
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $cancelId = (int) ($_POST['advice_id'] ?? 0);

    if (empty($cancelId)) {
        $_SESSION['flash_error'] = "Invalid transaction.";
        header("Location: transaction-new.php{$redirectQS}");
        exit;
    }

    $statusStmt = $conn->prepare("SELECT status, check_number, bankadvicenumber FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$cancelId]);
    $rowInfo = $statusStmt->fetch(PDO::FETCH_ASSOC);
    $currentStatus = $rowInfo['status'] ?? null;
    $checkNumberInfo = $rowInfo['check_number'] ?? 'N/A';
    $adviceNumberInfo = $rowInfo['bankadvicenumber'] ?? 'N/A';

    if ($currentStatus !== 'Forwarded for Review') {
        $_SESSION['flash_error'] = "This transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}) can no longer be cancelled because its status is already \"{$currentStatus}\".";
        header("Location: transaction-new.php{$redirectQS}");
        exit;
    }

    try {
        $conn->beginTransaction(); 

        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice SET status = ? WHERE advice_id = ?
        ");
        $updStmt->execute(['Pending-Encoder', $cancelId]);

        $delStmt = $conn->prepare("
            DELETE FROM ada_transmittalhistory
            WHERE transmittal_id = (
                SELECT transmittal_id FROM ada_transmittalhistory
                WHERE advice_id = ?
                ORDER BY transaction_date DESC, transmittal_id DESC
                LIMIT 1
            )
        ");
        $delStmt->execute([$cancelId]);

        $conn->commit(); // --- DB TRANSACTION END (success) ---
        $_SESSION['flash_success'] = "Forwarding cancelled for transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}).";

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['flash_error'] = "Error cancelling transaction (Advice #{$adviceNumberInfo}, Check #{$checkNumberInfo}): " . $e->getMessage();
    }

    header("Location: transaction-new.php{$redirectQS}");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnFinishBatch'])) {

    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    unset($_SESSION['active_batch_id']); // Alisin ang naka-store na batch id sa session

    header("Location: transaction-new.php{$redirectQS}");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // --- CSRF check (applies to lahat ng POST na hindi na-catch sa taas) ---
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $isUpdate = isset($_POST['btnUpdate']);
    $isSave   = isset($_POST['btnSave']);

    if ($isSave || $isUpdate) {

        // ---------- VALIDATION: required fields ----------
        $requiredFieldsMissing =
            empty($_POST['bank_id']) ||
            empty($_POST['fund_id']) ||
            empty($_POST['bankaccountnumber_id']) ||
            empty($_POST['payee_id']) ||
            ($isUpdate && empty($_POST['advice_id']));

        if ($requiredFieldsMissing) {
            $_SESSION['flash_error'] = "Please select Bank, Fund, Bank Account, and Payee from the list.";
            header("Location: transaction-new.php{$redirectQS}");
            exit;
        }

        foreach (['one' => '1%', 'two' => '2%', 'three' => '3%', 'five' => '5%', 'ten' => '10%'] as $field => $rate) {
            $taxValue = trim((string)($_POST[$field] ?? ''));
            if ($taxValue !== '' && preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)$/D', $taxValue) !== 1) {
                $_SESSION['flash_error'] = "Tax {$rate} must contain numbers only.";
                $_SESSION['old'] = $_POST;
                header("Location: transaction-new.php{$redirectQS}");
                exit;
            }
        }

        // Helper closures: convert empty string to null
        $toIntOrNull = fn($v) => (trim($v) === '') ? null : (int) trim($v);
        $toStrOrNull = fn($v) => (trim($v) === '') ? null : trim($v);

        $id          = $isUpdate ? (int) $_POST['advice_id'] : null;
        $checkNumber = $toStrOrNull($_POST['checknumber']);

        // ---------- VALIDATION: bank account must belong to selected bank ----------
        $matchStmt = $conn->prepare("
        SELECT COUNT(*) FROM ada_bankaccountnumber
        WHERE bankaccountnumber_id = ? AND bank_id = ?
        ");
        $matchStmt->execute([
        $toIntOrNull($_POST['bankaccountnumber_id']),
        $toIntOrNull($_POST['bank_id']),
        ]);

        if ($matchStmt->fetchColumn() == 0) {
        $_SESSION['flash_error'] = "Selected Bank Account Number does not match the selected Bank.";
        $_SESSION['old'] = $_POST; // Ibalik ang na-type na values sa form
        header("Location: transaction-new.php{$redirectQS}");
        exit;
        }

        // ---------- VALIDATION: check number must be unique ----------
        if ($checkNumber !== null) {
            if ($isUpdate) {
                // Exclude current record's own check number sa duplicate check
                $checkStmt = $conn->prepare("
                    SELECT COUNT(*) FROM ada_bankadvice WHERE check_number = ? AND advice_id != ?");
                $checkStmt->execute([$checkNumber, (int) $_POST['advice_id']]);
            } else {
                $checkStmt = $conn->prepare("
                    SELECT COUNT(*) FROM ada_bankadvice WHERE check_number = ?");
                $checkStmt->execute([$checkNumber]);
            }
            if ($checkStmt->fetchColumn() > 0) {
                $_SESSION['flash_error'] = "Check Number \"{$checkNumber}\" already exists.";
                $_SESSION['old'] = $_POST;
                header("Location: transaction-new.php{$redirectQS}");
                exit;
            }
        }

        // ---------- VALIDATION (UPDATE only): status must still be editable ----------
        if ($isUpdate) {
            $statusStmt = $conn->prepare("SELECT status FROM ada_bankadvice WHERE advice_id = ?");
            $statusStmt->execute([$id]);
            $currentStatus = $statusStmt->fetchColumn();

            if ($currentStatus !== 'Pending-Encoder') {
                $_SESSION['flash_error'] = "This transaction (Check #{$checkNumber}) can no longer be updated because its status is already \"{$currentStatus}\".";
                $_SESSION['old'] = $_POST;
                header("Location: transaction-new.php{$redirectQS}");
                exit;
            }
        }

        $advicedate = date('M d, Y g:i a');
        $status = 'Pending-Encoder'; // Default status para sa bagong/na-update na record

        $values = [
            $toIntOrNull($_POST['bank_id']),
            $toIntOrNull($_POST['fund_id']),
            $toIntOrNull($_POST['bankaccountnumber_id']),
            $toStrOrNull($_POST['obraccountcode']),
            $toStrOrNull($_POST['particulars']),
            $toIntOrNull($_POST['payee_id']),
            $checkNumber,
            $toStrOrNull($_POST['amount']),
            $toStrOrNull($_POST['one']),    // tax1
            $toStrOrNull($_POST['two']),    // tax2
            $toStrOrNull($_POST['three']),  // tax3
            $toStrOrNull($_POST['five']),   // tax5
            $toStrOrNull($_POST['ten']),    // tax10
            $toStrOrNull($_POST['voucherno']),
            $toStrOrNull($_POST['checkdate']),
            $advicedate,
            $user_id,
            $status,
        ];

        try {
            $conn->beginTransaction(); // --- DB TRANSACTION START ---

            if ($isUpdate) {
                // ---------- UPDATE existing record ----------
                $stmt = $conn->prepare("
                    UPDATE ada_bankadvice
                    SET bank_id = ?, fund_id = ?, bank_account_id = ?, obr_account_code = ?, particulars = ?, payee_id = ?, check_number = ?, amount = ?, tax1 = ?, tax2 = ?, tax3 = ?, tax5 = ?, tax10 = ?, voucher_no = ?, check_date = ?, advice_date = ?, user_id = ?, status = ?
                    WHERE advice_id = ?
                ");
                $stmt->execute([...$values, $id]);

                $numStmt = $conn->prepare("
                    SELECT bankadvicenumber, batch_id FROM ada_bankadvice WHERE advice_id = ?
                ");
                $numStmt->execute([$id]);
                $existingRow = $numStmt->fetch(PDO::FETCH_ASSOC);
                $currentBankAdviceNumber = $existingRow['bankadvicenumber'];
                $currentBatchId          = $existingRow['batch_id'];

            } else {
                // ---------- INSERT new record ----------
                $genStmt = $conn->query("SELECT generate_bankadvicenumber() AS bankadvicenumber");
                $freshBankAdviceNumber = $genStmt->fetch(PDO::FETCH_ASSOC)['bankadvicenumber'];

                if (empty($_SESSION['active_batch_id'])) {
                    // Allocate only on the first successful save attempt, not
                    // when an empty form is opened or closed.
                    $batchStmt = $conn->query("SELECT generate_batchid() AS batchid");
                    $_SESSION['active_batch_id'] = $batchStmt->fetch(PDO::FETCH_ASSOC)['batchid'];
                }
                $freshBatchId = $_SESSION['active_batch_id'];
                $batchId = $freshBatchId;

                $stmt = $conn->prepare("
                    INSERT INTO ada_bankadvice
                    (bank_id, fund_id, bank_account_id, obr_account_code, particulars, payee_id, check_number, amount, tax1, tax2, tax3, tax5, tax10, voucher_no, check_date, advice_date, user_id, status, bankadvicenumber, batch_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    RETURNING advice_id
                ");
                $stmt->execute([...$values, $freshBankAdviceNumber, $freshBatchId]);

                $id = (int) $stmt->fetchColumn(); // Bagong advice_id (galing sa RETURNING)
                $currentBankAdviceNumber = $freshBankAdviceNumber;
                $currentBatchId          = $freshBatchId;
            }

            // ---------- Log audit trail sa history table (parehong Save at Update) ----------
            $histStmt = $conn->prepare("
                INSERT INTO ada_bankadvicehistory
                (bank_id, fund_id, bank_account_id, obr_account_code, particulars, payee_id, check_number, amount, tax1, tax2, tax3, tax5, tax10, voucher_no, check_date, advice_date, user_id, advice_id, bankadvicenumber, batch_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $histStmt->execute([...array_slice($values, 0, 17), $id, $currentBankAdviceNumber, $currentBatchId]);

            // ---------- Kung Save (bagong transaction), gumawa ng unang transmittal history entry ----------
            if ($isSave) {
                $transmittalStmt = $conn->prepare("
                    INSERT INTO ada_transmittalhistory
                    (transaction, destination, remarks, transaction_date, user_id, status, advice_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $transmittalStmt->execute([
                    'Draft',
                    'Encoder',
                    null,
                    $advicedate,
                    $user_id,
                    'Pending-Encoder',
                    $id,
                ]);
            }

            $conn->commit(); // --- DB TRANSACTION END (success) ---

            // ---------- Prepare flash / session flags for the redirect (PRG pattern) ----------
            if ($isUpdate) {
                $_SESSION['trigger_clear'] = true; // Sabihin sa JS na i-clear ang form pagkatapos mag-update
            }

            $checkNumberLabel = $checkNumber !== null ? " (Check #{$checkNumber})" : "";
            $_SESSION['flash_success']    = ($isUpdate ? "Updated Successfully" : "Saved Successfully") . $checkNumberLabel;
            $_SESSION['old']              = $_POST; // Para ma-repopulate ang modal (auto-reopen)
            $_SESSION['old']['batchid']   = $currentBatchId;
            $_SESSION['next_checknumber'] = ($isSave && ctype_digit((string) $checkNumber))
                ? str_pad((string) ((int) $checkNumber + 1), strlen((string) $checkNumber), '0', STR_PAD_LEFT)
                : null; // Auto-increment next check number while retaining leading zeros.
            $_SESSION['was_save']         = $isSave; // remember this was a save, not an update

            $_SESSION['prompt_add_more']  = $isSave; // Magtatanong kung gusto pa mag-add ng isa pang transaction

        } catch (Exception $e) {
            $conn->rollBack(); // --- ROLLBACK kung may error ---
            $isDuplicateCheckNumber = $e instanceof PDOException
                && ($e->errorInfo[0] ?? $e->getCode()) === '23505'
                && strpos((string) ($e->errorInfo[2] ?? ''), 'ada_bankadvice_check_number_uq') !== false;
            if ($isDuplicateCheckNumber) {
                $_SESSION['flash_error'] = 'That check number has already been used. Please enter a different check number.';
            } else {
                error_log($e->getMessage());
                $_SESSION['flash_error'] = 'Error saving transaction. Please try again.';
            }
            $_SESSION['old']         = $_POST;
        }
        header("Location: transaction-new.php{$redirectQS}"); // PRG redirect, keep filter
        exit;
    }
}

$payees = $conn->query("
    SELECT DISTINCT payee_id, payee
    FROM ada_payeeindividualinfo
    ORDER BY payee ASC
");
$bankname = $conn->query("
    SELECT DISTINCT bank_id, bank_name
    FROM ada_bank
    ORDER BY bank_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
$fund = $conn->query("
    SELECT DISTINCT fund_id, fund_name
    FROM ada_fund
");
$bankaccountnumber = $conn->query("
    SELECT DISTINCT bankaccountnumber_id, account_number, bank_id
    FROM ada_bankaccountnumber
")->fetchAll(PDO::FETCH_ASSOC);
// Hindi ginagamit sa ibaba pero fetched (posibleng leftover code / unused)
$stmt2 = $conn->query("
    SELECT s.fund_id, s.fund_name, u.first_name
    FROM ada_fund s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    ORDER BY s.fund_id DESC
");

$sql = "
    SELECT s.advice_id, s.bankadvicenumber, s.batch_id, s.bank_id, s.fund_id,
           s.bank_account_id, s.payee_id, b.bank_name, f.fund_name, an.account_number,
           p.payee, s.obr_account_code, s.particulars, s.check_number, s.amount,
           s.tax1, s.tax2, s.tax3, s.tax5, s.tax10, s.voucher_no, s.check_date,
           s.advice_date, us.first_name, s.status
    FROM ada_bankadvice s
    LEFT JOIN ada_bank b ON s.bank_id = b.bank_id
    LEFT JOIN ada_fund f ON s.fund_id = f.fund_id
    LEFT JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
    LEFT JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
    LEFT JOIN \"user\" us ON s.user_id = us.user_id
";

$params = [];
$where = [];

$role = strtolower($_SESSION['user_role'] ?? '');
if ($role === 'drafter') {
    $where[] = "s.user_id = :scope_user_id";
    $params[':scope_user_id'] = (int) $user_id;
}

if ($isSearching) {
    $where[] = "(CAST(s.check_number AS TEXT) ILIKE :searchkw
              OR p.payee ILIKE :searchkw2
              OR b.bank_name ILIKE :searchkw3
              OR CAST(s.batch_id AS TEXT) ILIKE :searchkw4)";
    $params[':searchkw']  = "%{$checknumber}%";
    $params[':searchkw2'] = "%{$checknumber}%";
    $params[':searchkw3'] = "%{$checknumber}%";
    $params[':searchkw4'] = "%{$checknumber}%";
}

if ($dateFrom !== '') {
    $where[] = "DATE(s.advice_date) >= :date_from";
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = "DATE(s.advice_date) <= :date_to";
    $params[':date_to'] = $dateTo;
}
if ($statusFilter !== '') {
    $where[] = "s.status = :status_filter";
    $params[':status_filter'] = $statusFilter;
}
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY s.advice_id DESC"; // Pinaka-bagong transaction muna

// -------------------- Pagination setup --------------------
$perPage = 10;
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

// -------------------- Count total rows (para malaman ilang pages) --------------------
$countSql = str_replace(
    "SELECT s.advice_id, s.bankadvicenumber, s.batch_id, s.bank_id, s.fund_id,
           s.bank_account_id, s.payee_id, b.bank_name, f.fund_name, an.account_number,
           p.payee, s.obr_account_code, s.particulars, s.check_number, s.amount,
           s.tax1, s.tax2, s.tax3, s.tax5, s.tax10, s.voucher_no, s.check_date,
           s.advice_date, us.first_name, s.status",
    "SELECT COUNT(*)",
    $sql
); // Palitan ang SELECT columns ng COUNT(*) para makuha lang ang total bilang

// alisin ang ORDER BY para di mag-error sa count query
$countSqlClean = preg_replace('/ORDER BY.*$/', '', $countSql);
$countStmt = $conn->prepare($countSqlClean);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage)); // Ilang pages kailangan
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// -------------------- Final query na may LIMIT/OFFSET --------------------
$sql .= " LIMIT :limit OFFSET :offset";

$stmt3 = $conn->prepare($sql);
foreach ($params as $key => $val) {
    $stmt3->bindValue($key, $val);
}
$stmt3->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt3->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt3->execute();

$result3 = $stmt3->fetchAll(PDO::FETCH_ASSOC); // Final rows na ipapakita sa table
$showingFrom = $totalRows > 0 ? $offset + 1 : 0;
$showingTo = min($offset + count($result3), $totalRows);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>New Transaction - Bank Advice</title>
    <?php head(); ?>  <!-- Common <head> assets (CSS/JS libraries) galing sa template -->
    <style>
        .transaction-list-card {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        .transaction-list-card > .card-header {
            padding-left: 15px !important;
        }
        .transaction-list-card > .card-body {
            padding-left: 15px!important;
            padding-right: 15px!important;
        }

        /* Custom styling for Bank Advice fields */
        .new-transaction-btn {
            font-size: 16px;
            background-color: #f8f9fa;
            color: #444444;
            border: 1px solid #dddddd;
        }
        .new-transaction-btn:hover,
        .new-transaction-btn:focus {
            filter: brightness(0.92);
        }
        .field-group {
            margin-bottom: 8px;
        }
        .field-group .input-group-prepend .input-group-text {
            background-color: #f8f6d8; /* Very light cream yellow - label background ng bawat field */
            font-weight: 600;
            border-right: 1px solid #ccc;
            width: 100%;
        }
        .field-label {
            min-width: 160px; /* Consistent width ng mga labels sa left side ng bawat input */
        }
        #bankAdviceModal select.form-control {
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='8' viewBox='0 0 12 8'%3E%3Cpath d='m1 1 5 5 5-5' fill='none' stroke='%23495057' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 11px center;
            padding-right: 1.75rem;
        }
        #bankAdviceModal .modal-dialog {
            position: static;
            width: 100%;
            max-width: 1140px;
            margin: 0;
            pointer-events: auto;
        }
        #bankAdviceModal .modal-content {
            display: block;
            width: 100%;
            max-height: none;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }
        #bankAdviceModal .modal-header {
            background-color: #f7f4ed !important;
            border-bottom: 1px solid #d6d3ca;
            padding: 4px 8px;
        }
        #bankAdviceModal .modal-title {
            color: #444444;
            font-family: inherit;
            font-size: 16px;
            font-weight: 700;
        }
        #bankAdviceModal .modal-body {
            padding: 0;
            max-height: none;
            overflow: visible;
        }
        #bankAdviceModal .advice-form-container {
            margin: 0;
            border: 1px solid #c8c8c8;
            border-radius: .2rem;
            background-color: #fff;
            overflow: hidden;
        }
        #bankAdviceModal .advice-form-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 12px;
            align-items: start;
            padding: 8px;
        }
        #bankAdviceModal .advice-form-main,
        #bankAdviceModal .inline-setup-side {
            min-width: 0;
        }
        #bankAdviceModal .inline-setup-panel[hidden] {
            display: none !important;
        }
        #bankAdviceModal .account-setup-form-table {
            width: 100%;
            margin-bottom: 0;
            table-layout: fixed;
        }
        #bankAdviceModal .account-setup-form-table th,
        #bankAdviceModal .account-setup-form-table td {
            padding: 4px;
            vertical-align: middle;
        }
        #bankAdviceModal .account-setup-form-table thead th {
            background-color: #f7f4ed;
            color: #444444;
            font-weight: 700;
        }
        #bankAdviceModal .account-setup-form-table .account-setup-field-label,
        #bankAdviceModal .account-setup-form-table .account-setup-action-label {
            background-color: #f8f6d8;
        }
        #bankAdviceModal .account-setup-form-table .account-setup-field-label {
            width: 40%;
            font-weight: 400;
        }
        #bankAdviceModal .account-setup-form-table .account-setup-field-label label {
            margin: 0;
            font-weight: 400;
        }
        #bankAdviceModal .account-setup-form-table .form-control {
            min-width: 0;
        }
        #bankAdviceModal .account-setup-form-table [role="alert"] {
            margin: 2px 0 0;
        }
        .transaction-list-card[hidden],
        #bankAdviceModal[hidden] {
            display: none !important;
        }
        #bankAdviceModal:not([hidden]) {
            width: 100%;
            padding: 15px;
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            background-color: #fff;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        #bankAdviceModal .advice-form-fields {
            display: block;
            margin: 0;
        }
        #bankAdviceModal .advice-form-fields > .field-group {
            margin-bottom: 0;
        }
        #bankAdviceModal .field-label {
            flex: 0 0 50%;
            min-width: 50%;
            max-width: 50%;
            width: 50%;
        }
        #bankAdviceModal .input-group .input-group-text {
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 400;
            min-height: 28px;
            padding: 2px 8px;
        }
        #bankAdviceModal .input-group > .form-control,
        #bankAdviceModal .input-group > .input-group-append > .btn {
            min-height: 28px;
            height: auto;
        }
        #bankAdviceModal .input-group > .form-control {
            margin: 2px 4px;
            padding-top: 2px;
            padding-bottom: 2px;
            border-radius: .2rem;
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 400;
        }
        #bankAdviceModal .advice-form-fields .field-group + .field-group .input-group > .input-group-prepend > .input-group-text {
            border-top-width: 0;
        }
        #bankAdviceModal .advice-form-fields .input-group-append {
            margin: 4px;
        }
        #bankAdviceModal .advice-form-fields .input-group-append > .btn {
            border-radius: 0;
        }
        #bankAdviceModal .advice-form-fields .field-group .input-group-prepend > .input-group-text {
            border-radius: 0;
            border-left-width: 0;
        }
        #bankAdviceModal .advice-form-fields > .field-group:first-child .input-group-prepend > .input-group-text {
            border-top-width: 0;
        }
        #bankAdviceModal .advice-form-fields > .field-group:first-child .input-group > .input-group-prepend > .input-group-text {
            border-top-left-radius: .2rem;
        }
        #bankAdviceModal .advice-form-fields > .field-group:first-child .input-group > .form-control {
            border-top-right-radius: .2rem;
        }
        #bankAdviceModal .advice-form-fields > .field-group:last-child .input-group > .input-group-prepend > .input-group-text {
            border-bottom-left-radius: .2rem;
        }
        #bankAdviceModal .advice-form-fields > .field-group:last-child .input-group > .form-control {
            border-bottom-right-radius: .2rem;
        }
        #bankAdviceModal textarea.form-control {
            min-height: 60px;
        }
        #bankAdviceModal .tax-numeric-input {
            flex: 1 1 0;
            min-width: 0;
            margin: 4px !important;
            padding-left: 4px;
            padding-right: 4px;
            text-align: center;
            font-size: 14px !important;
        }
        #bankAdviceModal .modal-footer {
            justify-content: flex-start;
            align-items: stretch;
            padding: 0;
        }
        #bankAdviceModal .advice-form-footer-label {
            flex: 0 0 50%;
            align-self: stretch;
            margin: 0;
            background-color: #f8f6d8;
            border-right: 1px solid #dee2e6;
        }
        #bankAdviceModal .advice-form-footer-actions {
            display: flex;
            flex: 0 0 50%;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            margin: 0;
            padding: 4px;
            background-color: #fff;
            box-sizing: border-box;
        }
        @media (max-width: 767.98px) {
            #bankAdviceModal .advice-form-layout {
                grid-template-columns: minmax(0, 1fr);
            }
        }
        @media (max-width: 575.98px) {
            #bankAdviceModal .field-label {
                flex-basis: 40%;
                min-width: 40%;
                max-width: 40%;
                width: 40%;
            }
            #bankAdviceModal .advice-form-footer-label {
                flex-basis: 40%;
            }
            #bankAdviceModal .advice-form-footer-actions {
                flex-basis: 60%;
            }
        }

        #adviceDetailsModal .field-label {
            flex: 0 0 160px;
            min-width: 160px;
            max-width: 160px;
            width: 160px;
        }
        #adviceDetailsModal {
            max-width: 600px;
            margin: 0;
        }
        #adviceDetailsModal > .col-12 {
            padding-left: 0;
            padding-right: 0;
        }
        #adviceDetailsModal[hidden],
        #adviceRecordsList[hidden],
        #recordsPagination[hidden],
        #searchForm[hidden] {
            display: none !important;
        }
        #adviceDetailsModal .field-label .input-group-text {
            color: #212529;
        }

        #adviceDetailsModal .field-group {
            margin-bottom: 0;
        }

        #adviceDetailsModal .advice-details-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background-color: #f7f4ed;
            border: 1px solid #d6d3ca;
            border-radius: .2rem .2rem 0 0;
            color: #212529;
            font-size: 16px;
            font-weight: 700 !important;
            padding: 4px 8px;
        }
        #adviceDetailsModal .advice-details-heading > span {
            font-weight: 700 !important;
        }
        #adviceDetailsModal .advice-details-back,
        #adviceDetailsModal .advice-details-back:hover,
        #adviceDetailsModal .advice-details-back:focus,
        #adviceDetailsModal .advice-details-back:active,
        #bankAdviceModal .advice-details-back,
        #bankAdviceModal .advice-details-back:hover,
        #bankAdviceModal .advice-details-back:focus,
        #bankAdviceModal .advice-details-back:active,
        #adviceDetailsModal .advice-details-back i,
        #bankAdviceModal .advice-details-back i {
            color: #444444;
        }
        #adviceDetailsModal .advice-details-back,
        #bankAdviceModal .advice-details-back {
            font-size: 16px;
            font-weight: 400;
            padding: 2px 6px;
        }

        #adviceDetailsModal .input-group.input-group-sm > .input-group-prepend > .input-group-text,
        #adviceDetailsModal .input-group.input-group-sm > .form-control {
            min-height: 32px;
            height: auto;
        }

        #adviceDetailsModal .field-label .input-group-text {
            padding: 3px 8px;
        }

        #adviceDetailsModal .advice-detail-value {
            display: flex;
            align-items: center;
            min-width: 0;
            min-height: 32px;
            color: #212529;
            font-size: 15px;
            padding: 3px 12px;
        }

        #adviceDetailsModal #detailAdviceNumber { font-weight: 600; }
        #adviceDetailsModal #detailAmount {
            color: #212529;
            font-size: 18px;
            font-weight: 700;
        }
        #adviceDetailsModal #detailVoucherNumber {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-variant-numeric: tabular-nums;
        }

        #adviceDetailsModal #detailStatus {
            background-color: #fff;
        }

        #adviceDetailsModal #detailStatus .badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
        }

        #adviceDetailsModal .input-group.input-group-sm > .advice-detail-value-tall {
            min-height: 72px;
        }

        #adviceDetailsModal .col-12 > .field-group + .field-group .input-group > .input-group-prepend > .input-group-text,
        #adviceDetailsModal .col-12 > .field-group + .field-group .input-group > .form-control {
            border-top-width: 0;
        }
        #adviceDetailsModal .advice-details-heading + .field-group .input-group > .input-group-prepend > .input-group-text,
        #adviceDetailsModal .advice-details-heading + .field-group .input-group > .form-control {
            border-top-width: 0;
        }

        #adviceDetailsModal .field-group .input-group > *,
        #adviceDetailsModal .field-group .input-group-prepend > .input-group-text {
            border-radius: 0;
        }

        #adviceDetailsModal .col-12 > .field-group:last-child .input-group-prepend > .input-group-text {
            border-bottom-left-radius: .2rem;
        }

        #adviceDetailsModal .col-12 > .field-group:last-child .form-control {
            border-bottom-right-radius: .2rem;
        }

        #adviceDetailsModal .tax-rate-value {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            white-space: normal;
            overflow: visible;
        }

        #adviceDetailsModal .tax-rate-item {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        #adviceDetailsModal .tax-rate-badge {
            border-radius: 999px;
            color: #fff;
            font-size: 12px;
            font-weight: 700 !important;
            line-height: 1.2;
            padding: 2px 8px;
            background-color: #343a40;
        }
        #adviceDetailsModal .tax-rate-badge.tax-rate-1,
        #adviceDetailsModal .tax-rate-badge.tax-rate-2,
        #adviceDetailsModal .tax-rate-badge.tax-rate-3,
        #adviceDetailsModal .tax-rate-badge.tax-rate-5,
        #adviceDetailsModal .tax-rate-badge.tax-rate-10,
        #adviceDetailsModal .tax-rate-badge.is-active { background-color: #343a40; }
        #adviceDetailsModal .tax-rate-amount { color: #212529; font-size: 16px; font-weight: 600; }
        #adviceDetailsModal .tax-rate-amount.is-zero { color: #212529; }
        #adviceDetailsModal *:not(i) {
            font-family: inherit !important;
            font-size: 16px !important;
            font-weight: 400 !important;
        }
        #adviceDetailsModal .badge {
            font-size: 12px !important;
        }
        #adviceDetailsModal #detailStatus .badge {
            font-weight: 700 !important;
        }

        #transactionTable {
            table-layout: fixed;
            width: 100%;
            min-width: 1200px;
        }
        #transactionTable tbody tr:nth-of-type(odd) {
            background-color: #ffffff;
        }
        #transactionTable tbody tr:nth-of-type(even) {
            background-color: #f2f2f2;
        }
        #transactionTable tbody tr:hover {
            background-color: #e5e5e5;
        }

        #transactionTable th:nth-child(1) { width: 9%; }
        #transactionTable th:nth-child(2) { width: 8%; }
        #transactionTable th:nth-child(3) { width: 12%; }
        #transactionTable th:nth-child(4) { width: 14%; }
        #transactionTable th:nth-child(5) { width: 9%; }
        #transactionTable th:nth-child(6) { width: 14%; }
        #transactionTable th:nth-child(7),
        #transactionTable td:nth-child(7) {
            width: 10%;
            min-width: 110px;
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }
        #transactionTable th:nth-child(8),
        #transactionTable td:nth-child(8) {
            width: 9%;
            min-width: 90px;
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }
        #transactionTable th:nth-child(9),
        #transactionTable td:nth-child(9) {
            width: 9%;
            min-width: 100px;
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }
        #transactionTable th:nth-child(10),
        #transactionTable td:nth-child(10) {
            width: 12%;
            min-width: 150px;
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }

        #transactionTable th,
        #transactionTable td,
        .advice-details th,
        .advice-details td {
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .status-cell {
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .transaction-list-status-badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
            white-space: nowrap;
        }

        #transactionTable tbody tr.advice-row {
            cursor: pointer;
        }

        .advice-detail-value {
            height: auto;
            min-height: calc(1.5em + .5rem + 2px);
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .advice-detail-value-tall {
            min-height: 72px;
            align-items: flex-start;
        }

        .advice-detail-link {
            color: #007bff;
        }
        .advice-detail-link:hover,
        .advice-detail-link:focus {
            color: #007bff;
        }
        #adviceDetailsModal .advice-detail-actions {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
            margin-left: 8px;
        }
        #adviceDetailsModal .advice-detail-actions:empty {
            display: none;
        }
        #adviceDetailsModal .advice-detail-actions .btn {
            font-size: 13px !important;
            line-height: 1.4;
        }

        .transaction-search-action,
        .transaction-search-action i {
            color: #444444 !important;
            font-size: 16px;
        }
        .transaction-search-input {
            font-size: 16px;
        }
        .transaction-search-field {
            position: relative;
            flex: 0 1 280px;
            min-width: 0;
        }
        .transaction-search-field .transaction-search-input {
            width: 100%;
            max-width: none !important;
            padding-right: 1.5rem;
        }
        .transaction-search-clear {
            position: absolute;
            top: 50%;
            right: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #6c757d;
            line-height: 1;
            padding: .25rem;
            text-decoration: none !important;
        }
        .transaction-search-clear[hidden] {
            display: none !important;
        }

    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>            <!-- Top navigation bar -->
    <?php sidebar_app("eedmo"); ?> <!-- Left sidebar menu, "eedmo" module active -->
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">

                <!-- ======================= DATATABLE (Listahan ng Transactions) ======================= -->
                <h2 class="mb-3" style="font-size:28px;">Bank Advice
                    <span><small class="text-muted font-weight-light ml-1">List</small></span></h2>
                        <?php render_flash_messages(); ?>
                        <div class="card transaction-list-card">
                            <div class="card-header bg-white">
    <div class="d-flex mb-1 mt-1 align-items-center">

        <div class="d-flex align-items-center">
            <!-- Button to replace the transaction list with the new-entry form -->
            <button type="button"
                    class="btn new-transaction-btn btn-sm py-1 px-3"
                    onclick="clearInputnewtransaction(); showBankAdviceForm('save');">
                <i class="fas fa-plus mr-1"></i>
                New Transaction
            </button>

        </div>
    </div>
</div>
                            <div class="card-body">
                                <!-- Search form (by check number) -->
                                <form method="GET" id="searchForm" class="mb-2">
                                    <div class="d-flex flex-wrap justify-content-start align-items-center" style="gap: 5px;">
                                        <div class="transaction-search-field">
                                            <input type="text" name="checknumber" id="checknumberSearchInput" placeholder="Search Check Number, Batch No, Payee, or Bank..."
                                                value="<?= htmlspecialchars($checknumber) ?>"
                                                autocomplete="off" class="form-control form-control-sm transaction-search-input">
                                            <a href="?clear_search=1" id="clearSearchInput" class="transaction-search-clear transaction-search-action" aria-label="Clear search and results" title="Clear search and results" hidden>
                                                <i class="fas fa-times" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                        <input type="date" name="date_from" aria-label="Advice date from" title="Advice date from"
                                            value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>"
                                            class="form-control form-control-sm" style="width: 120px;">
                                        <input type="date" name="date_to" aria-label="Advice date to" title="Advice date to"
                                            value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>"
                                            class="form-control form-control-sm" style="width: 120px;">
                                        <select name="status" aria-label="Filter by status" class="form-control form-control-sm" style="width: 190px;">
                                            <option value="">All Statuses</option>
                                            <?php foreach ($statusOptions as $statusOption): ?>
                                                <option value="<?= htmlspecialchars($statusOption, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $statusOption ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($statusOption, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <a href="transaction-new.php?clear_search=1" class="btn btn-light btn-sm border shadow-sm transaction-search-action">
                                            <i class="fas fa-undo me-1"></i> Reset
                                        </a>
                                        <a href="<?= htmlspecialchars($printRecordsUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"
                                            class="btn btn-light btn-sm border shadow-sm transaction-search-action">
                                            <i class="fas fa-print me-1"></i> Print
                                        </a>
                                        <button type="button" class="btn btn-light btn-sm border shadow-sm transaction-search-action" name="btnprint" id="btnprint" onclick="printLatestBatch()">
                                            <i class="fas fa-print me-1"></i> Print Latest Batch
                                        </button>
                                    </div>
                                </form>

                                <!-- ============ TABLE: listahan ng lahat ng transaction records ============ -->
                                <div id="adviceRecordsList">
                                <div class="table-responsive">
                                        <table id="transactionTable" class="table table-bordered table-striped table-hover table-sm mb-0 align-middle">
                                            <thead class="align-middle text-start" style="background-color:#F7F4ED; color:#334155;">
                                                <tr>
                                                    <th class="fw-bold">Advice ID</th>
                                                    <th class="fw-bold">Batch No</th>
                                                    <th class="fw-bold">Advice Number</th>
                                                    <th class="fw-bold">Bank</th>
                                                    <th class="fw-bold">Check No.</th>
                                                    <th class="fw-bold">Payee</th>
                                                    <th class="fw-bold">Amount</th>
                                                    <th class="fw-bold">Check Date</th>
                                                    <th class="fw-bold">Date Advice</th>
                                                    <th class="fw-bold">Status</th>
                                                </tr>
                                            </thead>
                                            
                                        <tbody>
                                            <?php foreach ($result3 as $row): ?>
                                                <tr class="advice-row"
                                                    data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                    data-advice-number="<?= htmlspecialchars($row['bankadvicenumber']) ?>"
                                                    data-batch-number="<?= htmlspecialchars($row['batch_id']) ?>"
                                                    data-bank="<?= htmlspecialchars($row['bank_name']) ?>"
                                                    data-fund="<?= htmlspecialchars($row['fund_name']) ?>"
                                                    data-bank-account="<?= htmlspecialchars($row['account_number']) ?>"
                                                    data-check-number="<?= htmlspecialchars($row['check_number']) ?>"
                                                    data-obr-account-code="<?= htmlspecialchars($row['obr_account_code']) ?>"
                                                    data-payee="<?= htmlspecialchars($row['payee']) ?>"
                                                    data-particulars="<?= htmlspecialchars($row['particulars']) ?>"
                                                    data-amount="<?= htmlspecialchars(number_format($row['amount'], 2)) ?>"
                                                    data-tax-rates="<?= htmlspecialchars(json_encode([
                                                        ['rate' => '1%', 'amount' => number_format((float)($row['tax1'] ?? 0), 2)],
                                                        ['rate' => '2%', 'amount' => number_format((float)($row['tax2'] ?? 0), 2)],
                                                        ['rate' => '3%', 'amount' => number_format((float)($row['tax3'] ?? 0), 2)],
                                                        ['rate' => '5%', 'amount' => number_format((float)($row['tax5'] ?? 0), 2)],
                                                        ['rate' => '10%', 'amount' => number_format((float)($row['tax10'] ?? 0), 2)],
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-voucher-number="<?= htmlspecialchars($row['voucher_no']) ?>"
                                                    data-check-date="<?= htmlspecialchars($row['check_date']) ?>"
                                                    data-created-by="<?= htmlspecialchars($row['first_name']) ?>"
                                                    data-date-advice="<?= htmlspecialchars(date('M d, Y g:i a', strtotime($row['advice_date']))) ?>"
                                                    data-status="<?= htmlspecialchars($row['status']) ?>"
                                                    data-history-url="transactionnew-history.php?advice_id=<?= urlencode($row['advice_id']) ?>">
                                                    <td>
                                                        <!-- Link papunta sa history page ng specific advice_id -->
                                                        <a class="text-primary" href="transactionnew-history.php?advice_id=<?= urlencode($row['advice_id']) ?>">
                                                        <?= htmlspecialchars($row['advice_id']) ?>
                                                        </a><br>
                                                        <!-- EDIT + FORWARD buttons: makikita lang kung Pending-Encoder ang status -->
                                                        <?php if ($row['status'] === 'Pending-Encoder'): ?>
                                                        <button type="button" class="btn btn-danger btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            data-bank-id="<?= htmlspecialchars($row['bank_id']) ?>"
                                                            data-fund-id="<?= htmlspecialchars($row['fund_id']) ?>"
                                                            data-bankaccountnumber-id="<?= htmlspecialchars($row['bank_account_id']) ?>"
                                                            data-payee-id="<?= htmlspecialchars($row['payee_id']) ?>"
                                                            data-bank-name="<?= htmlspecialchars($row['bank_name']) ?>"
                                                            data-fund-name="<?= htmlspecialchars($row['fund_name']) ?>"
                                                            data-account-number="<?= htmlspecialchars($row['account_number']) ?>"
                                                            data-check-number="<?= htmlspecialchars($row['check_number']) ?>"
                                                            data-obr-accountcode="<?= htmlspecialchars($row['obr_account_code']) ?>"
                                                            data-payee="<?= htmlspecialchars($row['payee']) ?>"
                                                            data-particulars="<?= htmlspecialchars($row['particulars']) ?>"
                                                            data-amount="<?= htmlspecialchars((string) ($row['amount'] ?? '')) ?>"
                                                            data-tax-one="<?= htmlspecialchars((string) ($row['tax1'] ?? '')) ?>"
                                                            data-tax-two="<?= htmlspecialchars((string) ($row['tax2'] ?? '')) ?>"
                                                            data-tax-three="<?= htmlspecialchars((string) ($row['tax3'] ?? '')) ?>"
                                                            data-tax-five="<?= htmlspecialchars((string) ($row['tax5'] ?? '')) ?>"
                                                            data-tax-ten="<?= htmlspecialchars((string) ($row['tax10'] ?? '')) ?>"
                                                            data-voucher-no="<?= htmlspecialchars($row['voucher_no']) ?>"
                                                            data-check-date="<?= htmlspecialchars($row['check_date']) ?>"
                                                            onclick="newtransactioneditData(this); showBankAdviceForm('update');">
                                                            <i class="fa fa-pencil"></i> Edit
                                                            </button>
                                                        <button type="button" class="btn btn-primary btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            data-check-number="<?= htmlspecialchars($row['check_number']) ?>"
                                                            data-advice-number="<?= htmlspecialchars($row['bankadvicenumber']) ?>"
                                                            data-payee="<?= htmlspecialchars($row['payee']) ?>"
                                                            data-amount="<?= htmlspecialchars($row['amount']) ?>"
                                                            onclick="sendTransaction(this)">
                                                            <i class="fas fa-paper-plane"></i> Forward
                                                        </button>
                                                        <?php endif; ?>

                                                        <!-- RECEIVE button: makikita kung "Returned to Encoder" -->
                                                        <?php if ($row['status'] === 'Returned to Encoder'): ?>
                                                        <button type="button" class="btn btn-success btn-sm py-0 px-1">
                                                            <i class="fas fa-hand-holding mr-1"></i> Receive
                                                        </button><br>
                                                        <?php endif; ?>

                                                        <!-- CANCEL button: makikita kung "Forwarded for Review" -->
                                                        <?php if ($row['status'] === 'Forwarded for Review'): ?>
                                                        <button type="button" class="btn btn-warning btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            data-check-number="<?= htmlspecialchars($row['check_number']) ?>"
                                                            data-advice-number="<?= htmlspecialchars($row['bankadvicenumber']) ?>"
                                                            data-payee="<?= htmlspecialchars($row['payee']) ?>"
                                                            data-amount="<?= htmlspecialchars($row['amount']) ?>"
                                                            onclick="cancelTransaction(this)">
                                                            <i class="fas fa-ban"></i> Cancel
                                                        </button><br>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars((string) ($row['batch_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td>
                                                        <?= htmlspecialchars($row['bankadvicenumber']) ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['bank_name']) ?></td>
                                                    <td><?= htmlspecialchars($row['check_number']) ?></td>
                                                    <td><?= htmlspecialchars($row['payee']) ?></td>
                                                    <td><?= number_format($row['amount'], 2) ?></td>
                                                    <td><?= !empty($row['check_date']) ? htmlspecialchars(date('m/d/Y', strtotime($row['check_date'])), ENT_QUOTES, 'UTF-8') : '' ?></td>
                                                    <td><?= !empty($row['advice_date']) ? htmlspecialchars(date('m/d/Y', strtotime($row['advice_date'])), ENT_QUOTES, 'UTF-8') : '' ?></td>
                                                    <td class="status-cell">
                                                        <?php
                                                            $status = $row['status'] ?? '';
                                                            $statusClasses = [
                                                                'Pending-Encoder' => 'badge-secondary',
                                                                'Returned to Encoder' => 'badge-secondary',
                                                                'Forwarded for Review' => 'badge-info',
                                                                'Pending-Reviewer' => 'badge-warning',
                                                                'Forwarded for Approval' => 'badge-primary',
                                                                'Pending-Approval' => 'badge-warning',
                                                                'Approved' => 'badge-success',
                                                                'Disapproved' => 'badge-danger',
                                                            ];
                                                            $statusClass = $statusClasses[$status] ?? 'badge-secondary';
                                                        ?>
                                                        <span class="badge transaction-list-status-badge <?= $statusClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mt-3" id="recordsPagination">
                                    <p class="mb-2 mb-sm-0 text-muted small">
                                        Showing <?= $showingFrom ?> - <?= $showingTo ?> of <?= $totalRows ?> records
                                        <?php if ($isSearching): ?>
                                            for "<strong><?= htmlspecialchars($checknumber) ?></strong>"
                                        <?php endif; ?>
                                    </p>
                                    <?php if ($totalPages > 1): ?>
                                        <nav aria-label="Page navigation">
                                            <ul class="pagination pagination-sm mb-0">
                                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                                    <a class="page-link" href="<?= htmlspecialchars($paginationUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>" aria-label="Previous page">&laquo;</a>
                                                </li>
                                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                                        <a class="page-link" href="<?= htmlspecialchars($paginationUrl($p), ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                                                    </li>
                                                <?php endfor; ?>
                                                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                                    <a class="page-link" href="<?= htmlspecialchars($paginationUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>" aria-label="Next page">&raquo;</a>
                                                </li>
                                            </ul>
                                        </nav>
                                    <?php endif; ?>
                                </div>
                                </div>
                <!-- ======================= /DATATABLE ============================ -->
                <div id="adviceDetailsModal" aria-labelledby="adviceDetailsModalLabel" hidden>
                                    <div class="col-12">
                                        <div class="advice-details-heading" id="adviceDetailsModalLabel">
                                            <span>Advice Details</span>
                                            <button type="button" id="backToAdviceRecords" class="btn btn-light border btn-sm advice-details-back">
                                                <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                            </button>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Advice ID</span></div>
                                                <div class="form-control advice-detail-value">
                                                    <a class="advice-detail-link" id="detailAdviceId"></a>
                                                    <span id="detailAdviceActions" class="advice-detail-actions"></span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Batch No</span></div>
                                                <div class="form-control advice-detail-value" id="detailBatchNumber"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Advice No</span></div>
                                                <div class="form-control advice-detail-value" id="detailAdviceNumber"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Bank</span></div>
                                                <div class="form-control advice-detail-value" id="detailBank"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Fund</span></div>
                                                <div class="form-control advice-detail-value" id="detailFund"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Bank Account No</span></div>
                                                <div class="form-control advice-detail-value" id="detailBankAccount"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Check No</span></div>
                                                <div class="form-control advice-detail-value" id="detailCheckNumber"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">OBR Account Code</span></div>
                                                <div class="form-control advice-detail-value" id="detailObrAccountCode"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Payee</span></div>
                                                <div class="form-control advice-detail-value" id="detailPayee"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Particulars</span></div>
                                                <div class="form-control advice-detail-value advice-detail-value-tall" id="detailParticulars"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Amount</span></div>
                                                <div class="form-control advice-detail-value" id="detailAmount"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Tax Rate</span></div>
                                                <div class="form-control advice-detail-value tax-rate-value" id="detailTaxRate"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Voucher No</span></div>
                                                <div class="form-control advice-detail-value" id="detailVoucherNumber"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Check Date</span></div>
                                                <div class="form-control advice-detail-value" id="detailCheckDate"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Created by</span></div>
                                                <div class="form-control advice-detail-value" id="detailCreatedBy"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Date Advice</span></div>
                                                <div class="form-control advice-detail-value" id="detailDateAdvice"></div>
                                            </div>
                                        </div>
                                        <div class="field-group">
                                            <div class="input-group input-group-sm">
                                                <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Status</span></div>
                                                <div class="form-control advice-detail-value font-weight-bold text-dark" id="detailStatus"></div>
                                            </div>
                                        </div>
                                    </div>
                </div>
                </div>
                </div>
                <!-- ======================= INLINE TRANSACTION FORM ======================= -->
                <div id="bankAdviceModal" hidden aria-labelledby="bankAdviceModalLabel">
                    <div class="modal-dialog modal-xl" role="document">
                        <div class="modal-content">
                            <div class="modal-body">
                                <div class="advice-form-layout">
                                    <div class="advice-form-container">
                                        <div class="modal-header bg-light">
                                            <h6 class="modal-title fw-normal" id="bankAdviceModalLabel">
                                                Bank Advice
                                            </h6>
                                            <button type="button" class="btn btn-light border btn-sm advice-details-back" onclick="showAdviceRecordsList()" aria-label="Back to transaction list">
                                                <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                            </button>
                                        </div>
                                        <form method="POST" action="" autocomplete="off" class="advice-form-main">
                                        <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>"> <!-- CSRF -->

                                    <div class="row advice-form-fields">

                                            <!-- Batch Number (readonly, auto-generated) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Batch No</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="batchid" name="batchid" value="<?php echo htmlspecialchars($batchId); ?>" readonly>
                                                </div>
                                            </div>
                                            <!-- Bank Advice Number (readonly, auto-generated preview) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Bank Advice No</span>
                                                    </div>
                                                    <input type="text" class="form-control" name="bankadvicenumber" value="<?php echo $bankAdviceNumber; ?>" readonly>
                                                </div>
                                            </div>
                                            <!-- Bank -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Bank</span>
                                                    </div>
                                                    <select class="form-control" id="input1" name="bank_id" required>
                                                        <option value="">Select Bank</option>
                                                        <?php foreach ($bankname as $bank) { ?>
                                                            <option value="<?= htmlspecialchars($bank['bank_id']) ?>" <?= (string)($old['bank_id'] ?? '') === (string)$bank['bank_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($bank['bank_name']) ?>
                                                            </option>
                                                        <?php } ?>
                                                    </select>
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-secondary" onclick="showInlineSetupPanel('bank')" title="Add a bank">
                                                            <i class="fas fa-plus"></i> Add
                                                        </button>
                                                    </div>
                                                   <input type="hidden" id="advice_id" name="advice_id" value="<?= htmlspecialchars($old['advice_id'] ?? '') ?>"> <!-- Kailangan sa Update mode -->
                                                </div>
                                            </div>
                                            <!-- Fund -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Fund</span>
                                                    </div>
                                                    <select class="form-control" id="input2" name="fund_id" required>
                                                        <option value="">Select Fund</option>
                                                        <?php while ($funds = $fund->fetch(PDO::FETCH_ASSOC)) { ?>
                                                            <option value="<?= htmlspecialchars($funds['fund_id']) ?>" <?= (string)($old['fund_id'] ?? '') === (string)$funds['fund_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($funds['fund_name']) ?>
                                                            </option>
                                                        <?php } ?>
                                                    </select>
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-secondary" onclick="showInlineSetupPanel('fund')" title="Add a fund">
                                                            <i class="fas fa-plus"></i> Add
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Bank Account Number -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Bank Account No</span>
                                                    </div>
                                                    <select class="form-control" id="input3" name="bankaccountnumber_id" required disabled>
                                                        <option value="">--Select Bank first--</option>
                                                    </select>
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-secondary" onclick="showInlineSetupPanel('account')" title="Add a bank account number">
                                                            <i class="fas fa-plus"></i> Add
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Check Number (auto-filled kung meron auto-increment na value mula sa nakaraang save) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Check No</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="input4"
                                                           value="<?= htmlspecialchars($nextCheckNumber ?: ($old['checknumber'] ?? '')) ?>"
                                                           name="checknumber" required autocomplete="off">
                                                </div>
                                            </div>
                                            <!-- OBR Account Code -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">OBR Account Code</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="input5" name="obraccountcode" required autocomplete="off">
                                                </div>
                                            </div>
                                            <!-- Payee -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Payee</span>
                                                    </div>
                                                    <select class="form-control" id="input6" name="payee_id" required>
                                                        <option value="">Select Payee</option>
                                                        <?php while ($payee = $payees->fetch(PDO::FETCH_ASSOC)) { ?>
                                                            <option value="<?= htmlspecialchars($payee['payee_id']) ?>" <?= (string)($old['payee_id'] ?? '') === (string)$payee['payee_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($payee['payee']) ?>
                                                            </option>
                                                        <?php } ?>
                                                    </select>
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-secondary" onclick="showInlineSetupPanel('payee')" title="Add a payee">
                                                            <i class="fas fa-plus"></i> Add
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Particulars (textarea) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Particulars</span>
                                                    </div>
                                                    <textarea class="form-control" id="input7" name="particulars" required autocomplete="off" rows="3"></textarea>
                                                </div>
                                            </div>
                                            <!-- Amount (triggers convertAmount() JS on input, para sa "Amount in Words") -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Amount</span>
                                                    </div>
                                                    <input type="number" id="input8" step="0.01" min="0" class="form-control"
                                                           name="amount" oninput="convertAmount()" required autocomplete="off">
                                                </div>
                                            </div>
                                            <!-- Tax Rate breakdown fields (1%,2%,3%,5%,10%) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Tax Rate</span>
                                                    </div>
                                                    <input type="text" class="form-control mr-2 tax-numeric-input" name="one" id="input9" placeholder="1%" inputmode="decimal" value="<?= htmlspecialchars($old['one'] ?? '') ?>" autocomplete="off">
                                                    <input type="text" class="form-control mr-2 tax-numeric-input" name="two" id="input10" placeholder="2%" inputmode="decimal" value="<?= htmlspecialchars($old['two'] ?? '') ?>" autocomplete="off">
                                                    <input type="text" class="form-control mr-2 tax-numeric-input" name="three" id="input11" placeholder="3%" inputmode="decimal" value="<?= htmlspecialchars($old['three'] ?? '') ?>" autocomplete="off">
                                                    <input type="text" class="form-control mr-2 tax-numeric-input" name="five" id="input12" placeholder="5%" inputmode="decimal" value="<?= htmlspecialchars($old['five'] ?? '') ?>" autocomplete="off">
                                                    <input type="text" class="form-control tax-numeric-input" name="ten" id="input13" placeholder="10%" inputmode="decimal" value="<?= htmlspecialchars($old['ten'] ?? '') ?>" autocomplete="off">
                                                </div>
                                            </div>
                                            <!-- Voucher Number -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Voucher No</span>
                                                    </div>
                                                    <input type="text" class="form-control" name="voucherno" id="input14" required autocomplete="off">
                                                </div>
                                            </div>
                                            <!-- Check Date (date picker) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Check Date</span>
                                                    </div>
                                                    <input type="date" class="form-control" id="input15" name="checkdate" required>
                                                </div>
                                            </div>
                                            <!-- Amount in Words (readonly, auto-filled by convertAmount() JS) -->
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label">
                                                        <span class="input-group-text">Amount in Words</span>
                                                    </div>
                                                    <input type="text" class="form-control" name="amountinwords" id="input17" size="80" readonly required>
                                                </div>
                                            </div>
                                    </div>
                                <!-- BUTTONS: Save/Update (toggled via JS), Reset (new batch), Close -->
                                <div class="modal-footer bg-light">
                                    <div class="advice-form-footer-label" aria-hidden="true"></div>
                                    <div class="advice-form-footer-actions">
                                        <button type="submit" class="btn btn-info btn-sm" name="btnSave" id="btnSave">
                                            <i class="fas fa-save mr-1"></i> Save
                                        </button>
                                        <button type="submit" class="btn btn-info btn-sm" name="btnUpdate" id="btnUpdate" style="display:none;">
                                            <i class="fas fa-sync-alt mr-1"></i> Update
                                        </button>
                                        <button type="button" class="btn btn-secondary btn-sm" onclick="startNewBatch()">
                                            <i class="fas fa-redo mr-1"></i> Reset
                                        </button>
                                        <button type="button" class="btn btn-light btn-sm border" onclick="closeAndResetBatch()">
                                            Close
                                        </button>
                                    </div>
                                </div>
                                        </form>
                                    </div>
                                        <div class="inline-setup-side" id="bankAdviceSetup">
                                            <div class="inline-setup-panel" id="inlineAddBankPanel" hidden>
                                                <form id="inlineAddBankForm">
                                                    <table class="table table-bordered table-sm account-setup-form-table">
                                                        <thead><tr><th colspan="2">Add Bank</th></tr></thead>
                                                        <tbody>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineNewBank">Bank Name <span class="text-danger">*</span></label></th>
                                                                <td><input type="text" class="form-control form-control-sm" id="inlineNewBank" name="new_bank_name" placeholder="Enter Bank Name" required></td>
                                                            </tr>
                                                            <tr>
                                                                <td class="account-setup-action-label"></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="hideInlineSetupPanel(this)">Cancel</button>
                                                                    <button type="submit" class="btn btn-info btn-sm" id="inlineSaveBank"><i class="fas fa-save mr-1"></i> Save</button>
                                                                    <div id="inlineBankError" class="text-danger small mt-1" role="alert"></div>
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </form>
                                            </div>
                                            <div class="inline-setup-panel" id="inlineAddFundPanel" hidden>
                                                <form id="inlineAddFundForm">
                                                    <table class="table table-bordered table-sm account-setup-form-table">
                                                        <thead><tr><th colspan="2">Add Fund</th></tr></thead>
                                                        <tbody>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineNewFund">Fund <span class="text-danger">*</span></label></th>
                                                                <td><input type="text" class="form-control form-control-sm" id="inlineNewFund" name="new_fund_name" placeholder="Enter Fund" required></td>
                                                            </tr>
                                                            <tr>
                                                                <td class="account-setup-action-label"></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="hideInlineSetupPanel(this)">Cancel</button>
                                                                    <button type="submit" class="btn btn-info btn-sm" id="inlineSaveFund"><i class="fas fa-save mr-1"></i> Save</button>
                                                                    <div id="inlineFundError" class="text-danger small mt-1" role="alert"></div>
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </form>
                                            </div>
                                            <div class="inline-setup-panel" id="inlineAddAccountPanel" hidden>
                                                <form id="inlineAddAccountForm">
                                                    <table class="table table-bordered table-sm account-setup-form-table">
                                                        <thead><tr><th colspan="2">Add Account Number</th></tr></thead>
                                                        <tbody>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineAccountBank">Bank <span class="text-danger">*</span></label></th>
                                                                <td>
                                                                    <select class="form-control form-control-sm" id="inlineAccountBank" name="new_account_bank_id" required>
                                                                        <option value="">---Select Bank---</option>
                                                                        <?php foreach ($bankname as $bank) { ?>
                                                                            <option value="<?= htmlspecialchars($bank['bank_id']) ?>"><?= htmlspecialchars($bank['bank_name']) ?></option>
                                                                        <?php } ?>
                                                                    </select>
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineNewAccount">Account Number <span class="text-danger">*</span></label></th>
                                                                <td><input type="text" class="form-control form-control-sm" id="inlineNewAccount" name="new_account_number" placeholder="Enter Account Number" required></td>
                                                            </tr>
                                                            <tr>
                                                                <td class="account-setup-action-label"></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="hideInlineSetupPanel(this)">Cancel</button>
                                                                    <button type="submit" class="btn btn-info btn-sm" id="inlineSaveAccount"><i class="fas fa-save mr-1"></i> Save</button>
                                                                    <div id="inlineAccountError" class="text-danger small mt-1" role="alert"></div>
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </form>
                                            </div>
                                            <div class="inline-setup-panel" id="inlineAddPayeePanel" hidden>
                                                <form id="inlineAddPayeeForm">
                                                    <table class="table table-bordered table-sm account-setup-form-table">
                                                        <thead><tr><th colspan="2">Add Payee</th></tr></thead>
                                                        <tbody>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineNewPayee">Payee <span class="text-danger">*</span></label></th>
                                                                <td><input type="text" class="form-control form-control-sm" id="inlineNewPayee" name="new_payee" placeholder="Enter Payee" required></td>
                                                            </tr>
                                                            <tr>
                                                                <th scope="row" class="account-setup-field-label"><label for="inlineNewTin">TIN No <span class="text-danger">*</span></label></th>
                                                                <td><input type="text" class="form-control form-control-sm" id="inlineNewTin" name="new_tin_no" placeholder="Enter TIN No" inputmode="numeric" pattern="[0-9]{3}-[0-9]{3}-[0-9]{3}-[0-9]+" title="Enter TIN as 123-456-789-XXXX" required></td>
                                                            </tr>
                                                            <tr>
                                                                <td class="account-setup-action-label"></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="hideInlineSetupPanel(this)">Cancel</button>
                                                                    <button type="submit" class="btn btn-info btn-sm" id="inlineSavePayee"><i class="fas fa-save mr-1"></i> Save</button>
                                                                    <div id="inlinePayeeError" class="text-danger small mt-1" role="alert"></div>
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ===================== /INLINE TRANSACTION FORM ===================== -->
            </div>
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->

<div class="modal fade" id="transactionActionConfirmModal" tabindex="-1" role="dialog" aria-labelledby="transactionActionConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="font-family:'Poppins',sans-serif;">
            <div class="modal-header">
                <h5 class="modal-title" id="transactionActionConfirmTitle">Confirm Action</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p id="transactionActionConfirmMessage" class="mb-3"></p>
                <dl id="transactionActionConfirmDetails" class="mb-0"></dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="transactionActionConfirmButton">Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- ==================== EXTERNAL JS FILES (form behavior scripts) ==================== -->
<script src="../../assets/js/newtransactionDate.js?v=<?= filemtime('../../assets/js/newtransaction-editdata.js') ?>"></script>        <!-- Date-related helper (default check date, etc.) -->
<script src="../../assets/js/convertamount.js?v=<?= filemtime('../../assets/js/newtransaction-editdata.js') ?>"></script>            <!-- convertAmount() function: number-to-words -->
<script src="../../assets/js/newtransactionEnter.js?v=<?= filemtime('../../assets/js/newtransaction-editdata.js') ?>"></script>       <!-- Enter key navigation sa mga fields -->
<script src="../../assets/js/newtransaction-reset.js?v=<?= filemtime('../../assets/js/newtransaction-reset.js') ?>"></script>      <!-- clearInputnewtransaction() function -->
<script src="../../assets/js/newtransaction-editdata.js?v=<?= filemtime('../../assets/js/newtransaction-editdata.js') ?>"></script>   <!-- newtransactioneditData() - fill form mula sa data-* attributes ng Edit button -->

<script>
const bankAccountOptions = <?= json_encode(array_map(static function ($account) {
    return [
        'id' => (string)$account['bankaccountnumber_id'],
        'account_number' => (string)$account['account_number'],
        'bank_id' => (string)$account['bank_id'],
    ];
}, $bankaccountnumber), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

function updateBankAccountOptions(selectedAccountId = '') {
    const bankId = document.getElementById('input1').value;
    const accountSelect = document.getElementById('input3');
    accountSelect.replaceChildren();

    if (!bankId) {
        accountSelect.add(new Option('Select Bank first', ''));
        accountSelect.disabled = true;
        return;
    }

    const matchingAccounts = bankAccountOptions.filter(function (account) {
        return account.bank_id === bankId;
    });

    if (matchingAccounts.length === 0) {
        accountSelect.add(new Option('No accounts available', ''));
        accountSelect.disabled = true;
        return;
    }

    accountSelect.add(new Option('Select Account', ''));
    matchingAccounts.forEach(function (account) {
        accountSelect.add(new Option(account.account_number, account.id));
    });
    accountSelect.disabled = false;
    accountSelect.value = matchingAccounts.some(function (account) {
        return account.id === String(selectedAccountId);
    }) ? String(selectedAccountId) : '';
}

document.getElementById('input1').addEventListener('change', function () {
    updateBankAccountOptions();
});

updateBankAccountOptions(<?= json_encode((string)($old['bankaccountnumber_id'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>);

const inlineSetupPanels = {
    bank: document.getElementById('inlineAddBankPanel'),
    fund: document.getElementById('inlineAddFundPanel'),
    account: document.getElementById('inlineAddAccountPanel'),
    payee: document.getElementById('inlineAddPayeePanel')
};

function showInlineSetupPanel(type) {
    Object.keys(inlineSetupPanels).forEach(function (panelType) {
        inlineSetupPanels[panelType].hidden = panelType !== type;
    });

    const panel = inlineSetupPanels[type];
    const errorBox = panel.querySelector('[role="alert"]');
    errorBox.textContent = '';

    if (type === 'account') {
        const bankId = document.getElementById('input1').value;
        if (bankId) {
            document.getElementById('inlineAccountBank').value = bankId;
        }
    }

    const firstInput = panel.querySelector('input:not([type="hidden"]), select');
    if (firstInput) firstInput.focus();
}

function hideInlineSetupPanel(button) {
    const panel = button.closest('.inline-setup-panel');
    const form = panel.querySelector('form');
    form.reset();
    panel.querySelector('[role="alert"]').textContent = '';
    panel.hidden = true;
}

document.querySelectorAll('.tax-numeric-input').forEach(function (input) {
    input.addEventListener('input', function () {
        const numericValue = this.value.replace(/[^\d.]/g, '');
        const decimalPoint = numericValue.indexOf('.');
        this.value = decimalPoint === -1
            ? numericValue
            : numericValue.slice(0, decimalPoint + 1) + numericValue.slice(decimalPoint + 1).replace(/\./g, '');
    });
});

async function saveInlineSetup(form, buttonId, errorId, submitName, saveResult, failureMessage) {
    const button = document.getElementById(buttonId);
    const errorBox = document.getElementById(errorId);
    const payload = new FormData(form);
    payload.append('token', document.querySelector('#bankAdviceModal input[name="token"]').value);
    payload.append(submitName, '1');
    button.disabled = true;
    errorBox.textContent = '';

    try {
        const response = await fetch(window.location.href, {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || failureMessage);
        }
        saveResult(result);
        form.reset();
        form.closest('.inline-setup-panel').hidden = true;
    } catch (error) {
        errorBox.textContent = error.message || failureMessage;
    } finally {
        button.disabled = false;
    }
}

function addSelectOption(selectId, label, value, extraData) {
    const option = document.createElement('option');
    option.value = value;
    option.textContent = label;
    Object.assign(option.dataset, extraData || {});
    document.getElementById(selectId).appendChild(option);
}

document.getElementById('inlineAddPayeeForm').addEventListener('submit', function (event) {
    event.preventDefault();
    saveInlineSetup(this, 'inlineSavePayee', 'inlinePayeeError', 'btnAddPayeeInline', function (result) {
        addSelectOption('input6', result.payee, result.payee_id);
        document.getElementById('input6').value = result.payee_id;
    }, 'Could not save payee.');
});

document.getElementById('inlineNewTin').addEventListener('input', function () {
    const digits = this.value.replace(/\D/g, '');
    const groups = [];

    if (digits.length > 0) groups.push(digits.slice(0, 3));
    if (digits.length > 3) groups.push(digits.slice(3, 6));
    if (digits.length > 6) groups.push(digits.slice(6, 9));
    if (digits.length > 9) groups.push(digits.slice(9));

    this.value = groups.join('-');
});

document.getElementById('inlineAddBankForm').addEventListener('submit', function (event) {
    event.preventDefault();
    saveInlineSetup(this, 'inlineSaveBank', 'inlineBankError', 'btnAddBankInline', function (result) {
        addSelectOption('input1', result.bank_name, result.bank_id);
        const accountBankOption = document.createElement('option');
        accountBankOption.value = result.bank_id;
        accountBankOption.textContent = result.bank_name;
        document.getElementById('inlineAccountBank').appendChild(accountBankOption);
        document.getElementById('input1').value = result.bank_id;
        updateBankAccountOptions();
    }, 'Could not save bank.');
});

document.getElementById('inlineAddFundForm').addEventListener('submit', function (event) {
    event.preventDefault();
    saveInlineSetup(this, 'inlineSaveFund', 'inlineFundError', 'btnAddFundInline', function (result) {
        addSelectOption('input2', result.fund_name, result.fund_id);
        document.getElementById('input2').value = result.fund_id;
    }, 'Could not save fund.');
});

document.getElementById('inlineAddAccountForm').addEventListener('submit', function (event) {
    event.preventDefault();
    saveInlineSetup(this, 'inlineSaveAccount', 'inlineAccountError', 'btnAddAccountInline', function (result) {
        bankAccountOptions.push({
            id: String(result.bankaccountnumber_id),
            account_number: result.account_number,
            bank_id: String(result.bank_id)
        });
        document.getElementById('input1').value = result.bank_id;
        updateBankAccountOptions(result.bankaccountnumber_id);
    }, 'Could not save account number.');
});

// ==================== FORWARD BUTTON HANDLER ====================
let transactionActionConfirmCallback = null;

function showTransactionActionConfirm(title, message, details, confirmLabel, callback) {
    document.getElementById('transactionActionConfirmTitle').textContent = title;
    document.getElementById('transactionActionConfirmMessage').textContent = message;

    const detailsContainer = document.getElementById('transactionActionConfirmDetails');
    detailsContainer.innerHTML = '';
    details.forEach(function(detail) {
        const term = document.createElement('dt');
        term.textContent = detail.label + ':';
        term.style.marginBottom = '.05rem';
        const value = document.createElement('dd');
        value.textContent = detail.value;
        value.style.marginBottom = '.35rem';
        detailsContainer.appendChild(term);
        detailsContainer.appendChild(value);
    });

    document.getElementById('transactionActionConfirmButton').textContent = confirmLabel;
    transactionActionConfirmCallback = callback;
    $('#transactionActionConfirmModal').modal('show');
}

document.getElementById('transactionActionConfirmButton').addEventListener('click', function() {
    $('#transactionActionConfirmModal').modal('hide');
    if (typeof transactionActionConfirmCallback === 'function') {
        transactionActionConfirmCallback();
    }
    transactionActionConfirmCallback = null;
});

function sendTransaction(btn) {
    const adviceId = btn.getAttribute('data-advice-id');
    const checkNumber = btn.getAttribute('data-check-number') || 'N/A';
    const adviceNumber = btn.getAttribute('data-advice-number') || 'N/A';
    const payee = btn.getAttribute('data-payee') || 'N/A';
    const amount = btn.getAttribute('data-amount') || 'N/A';

    showTransactionActionConfirm(
        'Forward Transaction',
        'Forward this transaction to Reviewer?',
        [
            { label: 'Advice Number', value: adviceNumber },
            { label: 'Check Number', value: checkNumber },
            { label: 'Payee', value: payee },
            { label: 'Amount', value: amount }
        ],
        'Forward',
        function() {
            const token = document.querySelector('input[name="token"]').value;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'transaction-new.php';

            const fields = { token: token, advice_id: adviceId, btnSend: '1' };
            for (const key in fields) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = fields[key];
                form.appendChild(input);
            }

            document.body.appendChild(form);
            form.submit();
        }
    );
}

// ==================== CANCEL BUTTON HANDLER ====================
function cancelTransaction(btn) {
    const adviceId = btn.getAttribute('data-advice-id');
    const checkNumber = btn.getAttribute('data-check-number') || 'N/A';
    const adviceNumber = btn.getAttribute('data-advice-number') || 'N/A';
    const payee = btn.getAttribute('data-payee') || 'N/A';
    const amount = btn.getAttribute('data-amount') || 'N/A';

    showTransactionActionConfirm(
        'Cancel Forwarding',
        'Cancel forwarding for this transaction?',
        [
            { label: 'Advice Number', value: adviceNumber },
            { label: 'Check Number', value: checkNumber },
            { label: 'Payee', value: payee },
            { label: 'Amount', value: amount }
        ],
        'Cancel Forwarding',
        function() {
            const token = document.querySelector('input[name="token"]').value;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'transaction-new.php';

            const fields = { token: token, advice_id: adviceId, btnCancel: '1' };
            for (const key in fields) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = fields[key];
                form.appendChild(input);
            }

            document.body.appendChild(form);
            form.submit();
        }
    );
}

// ==================== RESET / NEW BATCH BUTTON HANDLER ====================
// ==================== RESET / NEW BATCH ====================

// Main reset function
function resetBatch(requireConfirmation = true) {
    // Confirmation only for Reset/New Batch button
    if (requireConfirmation) {
        showTransactionActionConfirm(
            'Reset Batch',
            'Reset form and clear the current batch?',
            [],
            'Reset',
            performResetBatch
        );
        return;
    }
    performResetBatch();
}

function performResetBatch() {

    const tokenInput = document.querySelector('input[name="token"]');

    if (!tokenInput) {
        console.error("Token input not found.");
        return;
    }

    const token = tokenInput.value;

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'transaction-new.php';

    // POST request
    const fields = {
        token: token,
        btnFinishBatch: '1'
    };

    for (const key in fields) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = fields[key];
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
}


// ==================== RESET / NEW BATCH BUTTON ====================
// May confirmation
function startNewBatch() {
    resetBatch(true);
}


// ==================== CLOSE BUTTON ====================
// Walang confirmation pero magre-reset pa rin
function closeAndResetBatch() {
    resetBatch(false);
}

</script>

<?php if ($reopenModal): ?>
<!-- Reopen the inline form after a validation error or successful save. -->
<script>
window.addEventListener("load", function () {
    showBankAdviceForm(<?= !empty($old['advice_id']) ? "'update'" : "'save'" ?>);
});
</script>
<?php endif; ?>

<?php if ($wasSave): ?>
<!-- Pag Save lang (hindi Update), i-focus ang OBR Account Code field para mabilis mag-type ng susunod -->
<script>
window.addEventListener("load", function () {
    document.getElementById("input5").focus();
});
</script>
<?php endif; ?>

<?php if ($triggerClear): ?>
<!-- Pagkatapos mag-Update, i-clear ang form at ibalik sa Save mode -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    clearInputnewtransaction();
    setBankAdviceModalMode('save');
});
</script>
<?php endif; ?>

<?php if ($promptAddMore): ?>
<style>
    .add-more-dialog-backdrop {
        position: fixed;
        inset: 0;
        z-index: 2000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        background: rgba(33, 37, 41, .48);
    }
    .add-more-dialog {
        width: min(100%, 420px);
        border: 1px solid #c8c8c8;
        border-radius: 4px;
        background: #fff;
        box-shadow: 0 4px 14px rgba(0, 0, 0, .24);
    }
    .add-more-dialog-title {
        margin: 0;
        padding: 12px 16px;
        border-bottom: 1px solid #d6d3ca;
        background: #f7f4ed;
        color: #444;
        font-size: 16px;
        font-weight: 700;
    }
    .add-more-dialog-message {
        margin: 0;
        padding: 18px 16px;
        color: #212529;
    }
    .add-more-dialog-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 0 16px 14px;
    }
</style>
<div class="add-more-dialog-backdrop" id="addMoreDialog" role="presentation">
    <section class="add-more-dialog" role="dialog" aria-modal="true" aria-labelledby="addMoreDialogTitle" aria-describedby="addMoreDialogMessage">
        <h2 class="add-more-dialog-title" id="addMoreDialogTitle">Transaction saved</h2>
        <p class="add-more-dialog-message" id="addMoreDialogMessage">Successfully saved. Add another transaction to this batch?</p>
        <div class="add-more-dialog-actions">
            <button type="button" class="btn btn-light border btn-sm" id="finishBatchButton">Finish batch</button>
            <button type="button" class="btn btn-info btn-sm" id="addAnotherButton">Add another</button>
        </div>
    </section>
</div>
<script>
window.addEventListener("load", function () {
    const dialog = document.getElementById('addMoreDialog');

    function submitFinishBatch() {
        // Finish the current batch, matching the former Cancel behavior.
        const token = document.querySelector('input[name="token"]').value;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'transaction-new.php';

        const fields = { token: token, btnFinishBatch: '1' };
        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();

    }

    document.getElementById('finishBatchButton').addEventListener('click', function () {
        dialog.remove();
        submitFinishBatch();
    });
    document.getElementById('addAnotherButton').addEventListener('click', function () {
        dialog.remove();
        showBankAdviceForm('save');
        document.getElementById('input5').focus();
    });
    document.getElementById('addAnotherButton').focus();
});
</script>
<?php endif; ?>

<script>
// ==================== TOGGLE Save/Update BUTTON VISIBILITY ====================
function setBankAdviceModalMode(mode) {
    const btnSave = document.getElementById('btnSave');
    const btnUpdate = document.getElementById('btnUpdate');
    if (!btnSave || !btnUpdate) return;

    if (mode === 'update') {
        btnSave.style.display = 'none';
        btnUpdate.style.display = '';
    } else {
        btnSave.style.display = '';
        btnUpdate.style.display = 'none';
    }
}
</script>
<script>
function printBatch(batchId) {
    const win = window.open(
        'print-batch.php?batch_id=' + encodeURIComponent(batchId),
        '_blank',
        'width=1200,height=800'
    );
    if (win) {
        win.focus();
    }
}
</script>
<script>
// ==================== PRINT LATEST BATCH BUTTON ====================
function printLatestBatch() {
    window.open(
        'print-batch.php?latest=1',
        '_blank',
        'width=1200,height=800'
    );
}
</script>
<script>
const checknumberSearchInput = document.getElementById('checknumberSearchInput');
const clearSearchInputButton = document.getElementById('clearSearchInput');
const autoFilterForm = document.getElementById('searchForm');

if (checknumberSearchInput && clearSearchInputButton) {
    const updateClearSearchButton = () => {
        clearSearchInputButton.hidden = checknumberSearchInput.value.length === 0;
    };

    checknumberSearchInput.addEventListener('input', updateClearSearchButton);
    updateClearSearchButton();
}

if (autoFilterForm) {
    let filterTimer;
    const checknumberInput = autoFilterForm.querySelector('[name="checknumber"]');
    const submitFilters = () => autoFilterForm.requestSubmit();

    if (checknumberInput) {
        checknumberInput.addEventListener('input', function () {
            clearTimeout(filterTimer);
            filterTimer = setTimeout(submitFilters, 350);
        });
    }
    autoFilterForm.querySelectorAll('input[type="date"], select').forEach(function (control) {
        control.addEventListener('change', submitFilters);
    });
}
</script>
<?php js(); ?> <!-- Common footer JS assets galing sa template -->
<script>
const adviceRecordsList = document.getElementById('adviceRecordsList');
const adviceDetailsPanel = document.getElementById('adviceDetailsModal');
const recordsPagination = document.getElementById('recordsPagination');
const adviceSearchForm = document.getElementById('searchForm');
const transactionListCard = document.querySelector('.transaction-list-card');
const bankAdviceFormView = document.getElementById('bankAdviceModal');

function showBankAdviceForm(mode) {
    setBankAdviceModalMode(mode);
    transactionListCard.hidden = true;
    adviceDetailsPanel.hidden = true;
    bankAdviceFormView.hidden = false;
}

function showAdviceRecordsList() {
    bankAdviceFormView.hidden = true;
    adviceDetailsPanel.hidden = true;
    transactionListCard.hidden = false;
    adviceRecordsList.hidden = false;
    recordsPagination.hidden = false;
    adviceSearchForm.hidden = false;
}

document.getElementById('transactionTable').addEventListener('click', function (event) {
    if (event.target.closest('a, button')) return;

    const row = event.target.closest('tr.advice-row');
    if (!row) return;

    const fields = {
        detailBatchNumber: 'batchNumber',
        detailAdviceNumber: 'adviceNumber',
        detailBank: 'bank',
        detailFund: 'fund',
        detailBankAccount: 'bankAccount',
        detailCheckNumber: 'checkNumber',
        detailObrAccountCode: 'obrAccountCode',
        detailPayee: 'payee',
        detailParticulars: 'particulars',
        detailAmount: 'amount',
        detailVoucherNumber: 'voucherNumber',
        detailCheckDate: 'checkDate',
        detailCreatedBy: 'createdBy',
        detailDateAdvice: 'dateAdvice',
        detailStatus: 'status'
    };

    const formatCheckDate = (value) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        if (!match) return value;
        return new Intl.DateTimeFormat('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        }).format(new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    };

    const adviceIdLink = document.getElementById('detailAdviceId');
    adviceIdLink.textContent = row.dataset.adviceId;
    adviceIdLink.href = row.dataset.historyUrl;
    const adviceActions = document.getElementById('detailAdviceActions');
    const actionButtons = row.querySelectorAll(
        'td:first-child .btn-danger, td:first-child .btn-primary, td:first-child .btn-success, td:first-child .btn-warning'
    );
    adviceActions.replaceChildren(...Array.from(actionButtons, (button) => button.cloneNode(true)));
    if (row.dataset.batchNumber) {
        const printButton = document.createElement('button');
        printButton.type = 'button';
        printButton.className = 'btn btn-light btn-sm border py-0 px-1';
        printButton.title = 'Print this batch';
        printButton.setAttribute('aria-label', 'Print this batch');
        printButton.innerHTML = '<i class="fas fa-print" aria-hidden="true"></i>';
        printButton.addEventListener('click', function () {
            printBatch(row.dataset.batchNumber);
        });
        adviceActions.appendChild(printButton);
    }
    Object.entries(fields).forEach(([elementId, dataKey]) => {
        document.getElementById(elementId).textContent = elementId === 'detailAmount'
            ? '' + row.dataset[dataKey]
            : elementId === 'detailStatus'
                ? row.dataset[dataKey].replace('Forwarded for Review', 'Forwarded for Review').replace('Forwarded for Approval', 'Forwarded for Approval')
                : elementId === 'detailCheckDate' && /^\d{4}-\d{2}-\d{2}$/.test(row.dataset[dataKey])
                    ? formatCheckDate(row.dataset[dataKey])
                : row.dataset[dataKey];
    });

    const statusContainer = document.getElementById('detailStatus');
    const statusText = row.dataset.status;
    const statusClasses = {
        'Pending-Encoder': 'badge-warning',
        'Returned to Encoder': 'badge-warning',
        'Forwarded for Review': 'badge-info',
        'Pending-Reviewer': 'badge-warning',
        'Forwarded for Approval': 'badge-primary',
        'Pending-Approval': 'badge-warning',
        'Approved': 'badge-success',
        'Disapproved': 'badge-danger',
        'Rejected': 'badge-danger'
    };
    const statusBadge = document.createElement('span');
    statusBadge.className = 'badge ' + (statusClasses[statusText] || 'badge-secondary');
    statusBadge.textContent = statusText;
    statusContainer.replaceChildren(statusBadge);

    const taxRateContainer = document.getElementById('detailTaxRate');
    taxRateContainer.replaceChildren();
    const taxRates = JSON.parse(row.dataset.taxRates);
    taxRates.forEach(({ rate, amount }) => {
        const numericAmount = Number.parseFloat(String(amount).replace(/,/g, ''));
        const item = document.createElement('span');
        item.className = 'tax-rate-item';

        const rateLabel = document.createElement('span');
        rateLabel.className = 'badge tax-rate-badge tax-rate-' + rate.replace('%', '');
        if (numericAmount > 0) {
            rateLabel.classList.add('is-active');
        }
        rateLabel.textContent = rate;

        const taxAmount = document.createElement('span');
        taxAmount.className = 'tax-rate-amount' + (numericAmount === 0 ? ' is-zero' : '');
        taxAmount.textContent = '' + amount;

        item.append(rateLabel, taxAmount);
        taxRateContainer.appendChild(item);
    });

    adviceRecordsList.hidden = true;
    adviceDetailsPanel.hidden = false;
    recordsPagination.hidden = true;
    adviceSearchForm.hidden = true;
});

document.getElementById('backToAdviceRecords').addEventListener('click', function () {
    adviceDetailsPanel.hidden = true;
    adviceRecordsList.hidden = false;
    recordsPagination.hidden = false;
    adviceSearchForm.hidden = false;
});
</script>
</body>
</html>
