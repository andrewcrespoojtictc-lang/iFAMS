<?php
date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";
include "flash_message.php";

$current_page      = "transaction-processing-reviewer";
$current_section    = "transaction-processing-reviewer";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*------------------------------
    SESSION / FLASH DATA
------------------------------*/
$user_id = $_SESSION['user_id'];
$_SESSION['token'] ??= bin2hex(random_bytes(32));

/*==============================================================
    HANDLE POST (RECEIVE - REVIEWER RECEIVES THE TRANSACTION)
    Only allowed when the record's CURRENT status (fetched fresh
    from the DB) is 'Forwarded for Review'. On receive:
        ada_bankadvice.status -> 'Pending-Review'
        ada_transmittalhistory gets a new row:
            transaction      = 'Receive'
            destination      = 'Reviewer'
            remarks          = NULL
            transaction_date = current date/time
            user_id          = $user_id
            status           = 'Pending-Review'
            advice_id        = the received record's id
==============================================================*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnReceive'])) {

    /*------------------------------
        CSRF VALIDATION
    ------------------------------*/
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $receiveId = (int) ($_POST['advice_id'] ?? 0);

    if (empty($receiveId)) {
        $_SESSION['flash_error'] = "Invalid transaction.";
        header("Location: reviewer-transactions.php");
        exit;
    }

    /*------------------------------
        STATUS GUARD
        Only allow receive if the record's CURRENT status
        (fetched fresh from the DB, not trusted from the
        page/form) is still 'Forwarded for Review'.
    ------------------------------*/
    $statusStmt = $conn->prepare("SELECT status FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$receiveId]);
    $currentStatus = $statusStmt->fetchColumn();

    if ($currentStatus !== 'Forwarded for Review') {
        $_SESSION['flash_error'] = "This transaction can no longer be received because its status is already \"{$currentStatus}\".";
        $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
        $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
        header("Location: reviewer-transactions.php{$redirectQuery}");
        exit;
    }

    $receiveDate = date('M d, Y g:i a');

    try {
        $conn->beginTransaction();

        /*------------------------------
            UPDATE STATUS ON ada_bankadvice
            Forwarded for Review -> Pending-Review
        ------------------------------*/
        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice SET status = ? WHERE advice_id = ?
        ");
        $updStmt->execute(['Pending-Reviewer', $receiveId]);

        /*------------------------------
            INSERT TRANSMITTAL HISTORY
        ------------------------------*/
        $transmittalStmt = $conn->prepare("
            INSERT INTO ada_transmittalhistory
            (transaction, destination, remarks, transaction_date, user_id, status, advice_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $transmittalStmt->execute([
            'Receive',
            'Reviewer',
            null,
            $receiveDate,
            $user_id,
            'Pending-Reviewer',
            $receiveId,
        ]);

        $conn->commit();
        $_SESSION['flash_success'] = "Transaction received.";

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['flash_error'] = "Error receiving transaction: " . $e->getMessage();
    }

    $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
    $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
    header("Location: reviewer-transactions.php{$redirectQuery}");
    exit;
}

/*==============================================================
    HANDLE POST (FORWARD - REVIEWER FORWARDS TO APPROVER)
    Only allowed when the record's CURRENT status (fetched fresh
    from the DB) is 'Pending-Review'. On forward:
        ada_bankadvice.status -> 'Forwarded for Approval'
        ada_transmittalhistory gets a new row:
            transaction      = 'Send'
            destination      = 'Approver'
            remarks          = NULL
            transaction_date = current date/time
            user_id          = $user_id
            status           = 'Forwarded for Approval'
            advice_id        = the forwarded record's id
==============================================================*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnForward'])) {

    /*------------------------------
        CSRF VALIDATION
    ------------------------------*/
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $forwardId = (int) ($_POST['advice_id'] ?? 0);

    if (empty($forwardId)) {
        $_SESSION['flash_error'] = "Invalid transaction.";
        header("Location: reviewer-transactions.php");
        exit;
    }

    /*------------------------------
        STATUS GUARD
        Only allow forward if the record's CURRENT status
        (fetched fresh from the DB, not trusted from the
        page/form) is still 'Pending-Review'.
    ------------------------------*/
    $statusStmt = $conn->prepare("SELECT status FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$forwardId]);
    $currentStatus = $statusStmt->fetchColumn();

    if ($currentStatus !== 'Pending-Reviewer') {
        $_SESSION['flash_error'] = "This transaction can no longer be forwarded because its status is already \"{$currentStatus}\".";
        $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
        $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
        header("Location: reviewer-transactions.php{$redirectQuery}");
        exit;
    }

    $forwardDate = date('M d, Y g:i a');

    try {
        $conn->beginTransaction();

        /*------------------------------
            UPDATE STATUS ON ada_bankadvice
            Pending-Review -> Forwarded for Approval
        ------------------------------*/
        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice SET status = ? WHERE advice_id = ?
        ");
        $updStmt->execute(['Forwarded for Approval', $forwardId]);

        /*------------------------------
            INSERT TRANSMITTAL HISTORY
        ------------------------------*/
        $transmittalStmt = $conn->prepare("
            INSERT INTO ada_transmittalhistory
            (transaction, destination, remarks, transaction_date, user_id, status, advice_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $transmittalStmt->execute([
            'Send',
            'Approver',
            null,
            $forwardDate,
            $user_id,
            'Forwarded for Approval',
            $forwardId,
        ]);

        $conn->commit();
        $_SESSION['flash_success'] = "Transaction forwarded to Approver.";

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['flash_error'] = "Error forwarding transaction: " . $e->getMessage();
    }

    $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
    $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
    header("Location: reviewer-transactions.php{$redirectQuery}");
    exit;
}

/*==============================================================
    HANDLE POST (CANCEL - REVERT FORWARD TO APPROVER)
    Only allowed when the record's CURRENT status (fetched fresh
    from the DB) is 'Forwarded for Approval'. On cancel:
        ada_bankadvice.status -> 'Pending-Review'
        the latest 'Send'/'Forwarded for Approval' transmittal
        history row for this advice_id is removed.
==============================================================*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnCancel'])) {

    /*------------------------------
        CSRF VALIDATION
    ------------------------------*/
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $cancelId = (int) ($_POST['advice_id'] ?? 0);

    if (empty($cancelId)) {
        $_SESSION['flash_error'] = "Invalid transaction.";
        header("Location: reviewer-transactions.php");
        exit;
    }

    /*------------------------------
        STATUS GUARD
        Only allow cancel if the record's CURRENT status
        (fetched fresh from the DB, not trusted from the
        page/form) is still 'Forwarded for Approval'.
    ------------------------------*/
    $statusStmt = $conn->prepare("SELECT status FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$cancelId]);
    $currentStatus = $statusStmt->fetchColumn();

    if ($currentStatus !== 'Forwarded for Approval') {
        $_SESSION['flash_error'] = "This transaction can no longer be cancelled because its status is already \"{$currentStatus}\".";
        $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
        $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
        header("Location: reviewer-transactions.php{$redirectQuery}");
        exit;
    }

    try {
        $conn->beginTransaction();

        /*------------------------------
            REVERT STATUS ON ada_bankadvice
            back to Pending-Review
        ------------------------------*/
        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice SET status = ? WHERE advice_id = ?
        ");
        $updStmt->execute(['Pending-Reviewer', $cancelId]);

        /*------------------------------
            DELETE LATEST TRANSMITTAL HISTORY ROW
            for this advice_id (removes the most recent
            'Send' record that forwarded it for approval).
        ------------------------------*/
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

        $conn->commit();
        $_SESSION['flash_success'] = "Forwarding to Approver cancelled.";

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['flash_error'] = "Error cancelling transaction: " . $e->getMessage();
    }

    $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
    $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
    header("Location: reviewer-transactions.php{$redirectQuery}");
    exit;
}

/*==============================================================
    HANDLE POST (UPDATE - REVIEWER EDITS PENDING TRANSACTION)
==============================================================*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['btnUpdate'])) {
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    $updateId = (int) ($_POST['advice_id'] ?? 0);
    if (empty($updateId)) {
        $_SESSION['flash_error'] = "Invalid transaction ID.";
        header("Location: reviewer-transactions.php");
        exit;
    }
    $editReturnParams = ['edit_id' => $updateId];
    $editReturnCheckNumber = trim($_POST['checknumber'] ?? '');
    if ($editReturnCheckNumber !== '') {
        $editReturnParams['checknumber'] = $editReturnCheckNumber;
    }
    $editReturnQuery = '?' . http_build_query($editReturnParams);

    // Status guard: ensure it's still Pending-Review
    $statusStmt = $conn->prepare("SELECT status FROM ada_bankadvice WHERE advice_id = ?");
    $statusStmt->execute([$updateId]);
    $currentStatus = $statusStmt->fetchColumn();

    if ($currentStatus !== 'Pending-Reviewer') {
        $_SESSION['flash_error'] = "This transaction cannot be edited because its status is already \"{$currentStatus}\".";
        $redirectCheckNumber = trim($_POST['checknumber'] ?? '');
        $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
        header("Location: reviewer-transactions.php{$redirectQuery}");
        exit;
    }

    $bank_id          = (int) ($_POST['bank_id'] ?? 0);
    $fund_id          = (int) ($_POST['fund_id'] ?? 0);
    $bank_account_id  = (int) ($_POST['bank_account_id'] ?? 0);
    $obr_account_code = trim($_POST['obraccountcode'] ?? '');
    $payee_id         = (int) ($_POST['payee_id'] ?? 0);
    $particulars      = trim($_POST['particulars'] ?? '');
    $check_number     = trim($_POST['check_number'] ?? '');
    $amount           = filter_var($_POST['amount'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $voucher_no       = trim($_POST['voucher_no'] ?? '');
    $check_date       = trim($_POST['checkdate'] ?? '') ?: null;

    $tax1  = filter_var($_POST['onepercent']   ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $tax2  = filter_var($_POST['twopercent']   ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $tax3  = filter_var($_POST['threepercent'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $tax5  = filter_var($_POST['fivepercent']  ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $tax10 = filter_var($_POST['tenpercent']   ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

    // Coerce blank tax fields to 0 rather than empty string
    $tax1  = ($tax1  === '' || $tax1  === false) ? 0 : $tax1;
    $tax2  = ($tax2  === '' || $tax2  === false) ? 0 : $tax2;
    $tax3  = ($tax3  === '' || $tax3  === false) ? 0 : $tax3;
    $tax5  = ($tax5  === '' || $tax5  === false) ? 0 : $tax5;
    $tax10 = ($tax10 === '' || $tax10 === false) ? 0 : $tax10;

    /*------------------------------
        DUPLICATE CHECK NUMBER GUARD
        Reject the update if another record (different
        advice_id) already uses this check_number.
    ------------------------------*/
    $dupStmt = $conn->prepare("
        SELECT advice_id FROM ada_bankadvice
        WHERE check_number = ? AND advice_id != ?
        LIMIT 1
    ");
    $dupStmt->execute([$check_number, $updateId]);

    if ($dupStmt->fetchColumn() !== false) {
        $_SESSION['flash_error'] = "Check Number \"{$check_number}\" is already used by another transaction.";
        header("Location: reviewer-transactions.php{$editReturnQuery}");
        exit;
    }

    /*------------------------------
        BANK / ACCOUNT MATCH GUARD
        The selected bank_account_id must belong to the
        selected bank_id in ada_bankaccountnumber, otherwise
        reject the update.
    ------------------------------*/
    $acctStmt = $conn->prepare("
        SELECT bank_id FROM ada_bankaccountnumber WHERE bankaccountnumber_id = ?
    ");
    $acctStmt->execute([$bank_account_id]);
    $acctBankId = $acctStmt->fetchColumn();

    if ($acctBankId === false || (int) $acctBankId !== $bank_id) {
        $_SESSION['flash_error'] = "The selected Bank Account Number does not belong to selected bank.";
        header("Location: reviewer-transactions.php{$editReturnQuery}");
        exit;
    }

    try {
        $conn->beginTransaction();

        $updStmt = $conn->prepare("
            UPDATE ada_bankadvice
            SET bank_id = ?,
                fund_id = ?,
                bank_account_id = ?,
                obr_account_code = ?,
                payee_id = ?,
                particulars = ?,
                check_number = ?,
                amount = ?,
                voucher_no = ?,
                check_date = ?,
                tax1 = ?,
                tax2 = ?,
                tax3 = ?,
                tax5 = ?,
                tax10 = ?
            WHERE advice_id = ?
        ");
        $updStmt->execute([
            $bank_id,
            $fund_id,
            $bank_account_id,
            $obr_account_code,
            $payee_id,
            $particulars,
            $check_number,
            $amount,
            $voucher_no,
            $check_date,
            $tax1,
            $tax2,
            $tax3,
            $tax5,
            $tax10,
            $updateId,
        ]);

        /*------------------------------
            INSERT INTO ada_bankadvicehistory
            Snapshot of the updated record, tagged with the
            user who performed the update and the CURRENT
            date/time (not the original advice_date), so we
            can trace who edited what and when.
        ------------------------------*/
        $advStmt = $conn->prepare("
            SELECT bankadvicenumber FROM ada_bankadvice WHERE advice_id = ?
        ");
        $advStmt->execute([$updateId]);
        $adviceRow  = $advStmt->fetch(PDO::FETCH_ASSOC);
        $adviceNo   = $adviceRow['bankadvicenumber'] ?? null;
        $updatedDate = date('Y-m-d H:i:sO'); // current date/time of this update

        $histStmt = $conn->prepare("
            INSERT INTO ada_bankadvicehistory
            (bank_id, fund_id, bank_account_id, obr_account_code, particulars,
             payee_id, check_number, amount, tax1, tax2, tax3, tax5, tax10,
             voucher_no, check_date, advice_date, user_id, advice_id, bankadvicenumber)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $histStmt->execute([
            $bank_id,
            $fund_id,
            $bank_account_id,
            $obr_account_code,
            $particulars,
            $payee_id,
            $check_number,
            $amount,
            $tax1,
            $tax2,
            $tax3,
            $tax5,
            $tax10,
            $voucher_no,
            $check_date,
            $updatedDate,
            $user_id,
            $updateId,
            $adviceNo,
        ]);

        $conn->commit();
        $_SESSION['flash_success'] = "Transaction updated successfully.";
    } catch (Exception $e) {
        $conn->rollBack();
        $isDuplicateCheckNumber = $e instanceof PDOException
            && ($e->errorInfo[0] ?? $e->getCode()) === '23505'
            && strpos((string) ($e->errorInfo[2] ?? ''), 'ada_bankadvice_check_number_uq') !== false;
        if ($isDuplicateCheckNumber) {
            $_SESSION['flash_error'] = 'That check number has already been used. Please enter a different check number.';
        } else {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = 'Error updating transaction. Please try again.';
        }
        header("Location: reviewer-transactions.php{$editReturnQuery}");
        exit;
    }

    $redirectCheckNumber = $check_number;
    $redirectQuery = $redirectCheckNumber !== '' ? '?checknumber=' . urlencode($redirectCheckNumber) : '';
    header("Location: reviewer-transactions.php{$redirectQuery}");
    exit;
}

/*==============================================================
    LOOKUP LISTS FOR EDIT FORM DROPDOWNS
==============================================================*/
$banks = $conn->query("SELECT bank_id, bank_name FROM ada_bank ORDER BY bank_name")->fetchAll(PDO::FETCH_ASSOC);
$funds = $conn->query("SELECT fund_id, fund_name FROM ada_fund ORDER BY fund_name")->fetchAll(PDO::FETCH_ASSOC);
$accounts = $conn->query("SELECT bankaccountnumber_id, account_number, bank_id FROM ada_bankaccountnumber ORDER BY account_number")->fetchAll(PDO::FETCH_ASSOC);
$payees = $conn->query("SELECT payee_id, payee FROM ada_payeeindividualinfo ORDER BY payee")->fetchAll(PDO::FETCH_ASSOC);

$editAdvice = null;
if (array_key_exists('edit_id', $_GET)) {
    $editAdviceId = filter_var($_GET['edit_id'], FILTER_VALIDATE_INT);
    if ($editAdviceId === false || $editAdviceId < 1) {
        $_SESSION['flash_error'] = "Invalid transaction ID.";
        header("Location: reviewer-transactions.php");
        exit;
    }

    $editStmt = $conn->prepare("
        SELECT advice_id, bankadvicenumber, batch_id, bank_id, fund_id, bank_account_id, payee_id,
               obr_account_code, particulars, check_number, amount,
               tax1, tax2, tax3, tax5, tax10, voucher_no, check_date, status
        FROM ada_bankadvice
        WHERE advice_id = :advice_id
          AND (
              :role != 'reviewer'
              OR EXISTS (
                  SELECT 1 FROM ada_transmittalhistory h
                  WHERE h.advice_id = ada_bankadvice.advice_id
                    AND h.user_id = :scope_user_id
              )
          )
    ");
    $editStmt->execute([
        ':advice_id' => $editAdviceId,
        ':role' => strtolower($_SESSION['user_role'] ?? ''),
        ':scope_user_id' => (int) $user_id,
    ]);
    $editAdvice = $editStmt->fetch(PDO::FETCH_ASSOC);

    if (!$editAdvice || $editAdvice['status'] !== 'Pending-Reviewer') {
        $_SESSION['flash_error'] = "This transaction can no longer be edited.";
        $redirectQuery = $checknumber !== '' ? '?checknumber=' . urlencode($checknumber) : '';
        header("Location: reviewer-transactions.php{$redirectQuery}");
        exit;
    }
}

/*==============================================================
    TRANSACTION LIST / SEARCH
    Only shows results when a check number has been searched.
    The search term is read from GET for search submissions and
    action redirects, then retained in the session so navigation
    back to this page from the dashboard or sidebar restores the
    filtered list. An explicitly submitted empty GET search clears
    the retained term.
    Records with status 'Pending-Encoder' are hidden here — they
    have not been forwarded by the Encoder yet, so the Reviewer
    has nothing to act on for them.
==============================================================*/
if (array_key_exists('checknumber', $_GET)) {
    $checknumber = trim((string) $_GET['checknumber']);
    $_SESSION['reviewer_checknumber'] = $checknumber;
} elseif (array_key_exists('checknumber', $_POST)) {
    $checknumber = trim((string) $_POST['checknumber']);
    $_SESSION['reviewer_checknumber'] = $checknumber;
} else {
    $checknumber = trim((string) ($_SESSION['reviewer_checknumber'] ?? ''));
}

$didSearch   = ($checknumber !== '');

$result3 = [];

if ($didSearch) {
    $sql = "
        SELECT s.advice_id,
               s.bankadvicenumber,
               s.batch_id,
               s.bank_id,
               s.fund_id,
               s.bank_account_id,
               s.payee_id,
               b.bank_name,
               f.fund_name,
               an.account_number,
               p.payee,
               s.obr_account_code,
               s.particulars,
               s.check_number,
               s.amount,
               s.tax1,
               s.tax2,
               s.tax3,
               s.tax5,
               s.tax10,
               s.voucher_no,
               s.check_date,
               s.advice_date,
               us.first_name,
               s.status
        FROM ada_bankadvice s
        LEFT JOIN ada_bank b ON s.bank_id = b.bank_id
        LEFT JOIN ada_fund f ON s.fund_id = f.fund_id
        LEFT JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
        LEFT JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
        LEFT JOIN \"user\" us ON s.user_id = us.user_id
        WHERE s.status != 'Pending-Encoder'
          AND CAST(s.check_number AS TEXT) = :checknumber
    ";
    $params = [':checknumber' => $checknumber];
    $role = strtolower($_SESSION['user_role'] ?? '');
    if ($role === 'reviewer') {
        $sql .= " AND (
            s.status = 'Forwarded for Review'
            OR EXISTS (
                SELECT 1 FROM ada_transmittalhistory h
                WHERE h.advice_id = s.advice_id
                  AND h.user_id = :scope_user_id
            )
        )";
        $params[':scope_user_id'] = (int) $user_id;
    }
    $sql .= " ORDER BY s.advice_id DESC";
    $stmt3 = $conn->prepare($sql);
    $stmt3->execute($params);

    $result3 = $stmt3->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title><?= $editAdvice ? 'Edit Bank Advice' : 'Review Transactions' ?></title>
    <?php head(); ?>
    <style>
        .reviewer-transaction-card {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        .reviewer-transaction-card > .card-body {
            padding-left: 24px !important;
            padding-top: 24px !important;
            padding-right: 15px !important;
        }

        .reviewer-edit-page-card {
            border: 1px solid #c8c8c8;
            background: #fff;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }

        .reviewer-edit-page-card > .card-body {
            background: #fff;
        }

        .field-group {
            margin-bottom: 8px;
        }

        .field-group .input-group-prepend .input-group-text {
            background-color: #f8f6d8;
            font-weight: 600;
            border-right: 1px solid #ccc;
            width: 100%;
        }

        .field-label {
            min-width: 120px;
            max-width: 120px;
            width: 120px;
            flex: 0 0 120px;
        }

        .row.mx-0 > .col-md-6:last-child .field-label .input-group-text {
            background-color: #f8f6d8;
        }

        .table-responsive > .row.mx-0 .field-group {
            margin-bottom: 0;
        }

        .table-responsive > .row.mx-0 .input-group.input-group-sm > .input-group-prepend > .input-group-text,
        .table-responsive > .row.mx-0 .input-group.input-group-sm > .form-control {
            min-height: 40px;
            height: auto;
        }

        .table-responsive > .row.mx-0 .field-group + .field-group .input-group > .input-group-prepend > .input-group-text,
        .table-responsive > .row.mx-0 .field-group + .field-group .input-group > .form-control {
            border-top-width: 0;
        }

        .table-responsive > .row.mx-0 .field-group .input-group > *,
        .table-responsive > .row.mx-0 .field-group .input-group-prepend > .input-group-text {
            border-radius: 0;
        }

        .table-responsive > .row.mx-0 .col-md-6 > .field-group:first-child .input-group-prepend > .input-group-text {
            border-top-left-radius: .2rem;
        }

        .table-responsive > .row.mx-0 .col-md-6 > .field-group:last-child .input-group-prepend > .input-group-text {
            border-bottom-left-radius: .2rem;
        }

        .table-responsive > .row.mx-0 .col-md-6 > .field-group:first-child .form-control {
            border-top-right-radius: .2rem;
        }

        .table-responsive > .row.mx-0 .col-md-6 > .field-group:last-child .form-control {
            border-bottom-right-radius: .2rem;
        }

        .advice-detail-value {
            display: flex;
            align-items: center;
            height: auto;
            min-height: calc(1.5em + .5rem + 2px);
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .table-responsive > .row.mx-0 .input-group.input-group-sm > .advice-detail-value {
            color: #111827;
            font-size: 15px;
            padding: 12px;
        }

        .table-responsive > .row.mx-0 .advice-detail-value.advice-detail-amount {
            color: #111827;
            font-size: 18px;
            font-weight: 700;
        }

        .table-responsive > .row.mx-0 .advice-detail-value.advice-detail-advice-number {
            font-weight: 600;
        }

        .advice-detail-value.advice-detail-monospace {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-variant-numeric: tabular-nums;
        }

        .tax-rate-value {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            min-width: 0;
            white-space: normal;
            overflow: visible;
        }

        .tax-rate-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .tax-rate-badge {
            border-radius: 999px;
            color: #fff;
            font-size: 12px;
            font-weight: 700 !important;
            line-height: 1.2;
            padding: 2px 8px;
            background-color: #343a40;
        }
        .tax-rate-badge.tax-rate-1,
        .tax-rate-badge.tax-rate-2,
        .tax-rate-badge.tax-rate-3,
        .tax-rate-badge.tax-rate-5,
        .tax-rate-badge.tax-rate-10,
        .tax-rate-badge.is-active { background-color: #343a40; }
        .tax-rate-amount { color: #1f2937; font-size: 16px; font-weight: 600; }
        .tax-rate-amount.is-zero { color: #9ca3af; }

        .transaction-list-header {
            align-items: center;
            display: flex;
            min-height: 42px;
            padding-bottom: 0.5rem;
            padding-top: 0.5rem;
        }

        .advice-detail-inline {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px 8px;
        }

        .advice-detail-actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
        }

        .advice-detail-value-tall {
            min-height: 72px;
        }

        .tax-rate-label {
            font-weight: 700;
            color: #343a40;
        }

        .advice-detail-link {
            color: #007bff;
        }

        .advice-detail-status {
            font-weight: 400;
            color: #212529;
        }

        .advice-detail-status .badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
        }

        .transaction-table-status-badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
        }

        .reviewer-edit-form {
            width: 100%;
            max-width: 600px;
        }

        .reviewer-edit-layout {
            display: block;
        }

        .reviewer-edit-main {
            min-width: 0;
            overflow: hidden;
            border: 1px solid #c8c8c8;
            border-radius: .2rem;
            background: #fff;
        }

        .reviewer-edit-form .advice-form-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background-color: #f7f4ed;
            border-bottom: 1px solid #d6d3ca;
            color: #444;
            font-size: 16px;
            font-weight: 700;
            padding: 4px 8px;
        }

        .reviewer-edit-form .advice-form-heading .btn {
            color: #444;
            font-size: 16px;
            font-weight: 400;
            padding: 2px 6px;
        }

        .reviewer-edit-form .advice-form-fields {
            display: block;
            margin: 0;
        }

        .reviewer-edit-form .advice-form-fields > .field-group {
            margin-bottom: 0;
        }

        .reviewer-edit-form .field-label {
            flex: 0 0 50%;
            min-width: 50%;
            max-width: 50%;
            width: 50%;
        }

        .reviewer-edit-form .input-group .input-group-text {
            color: #212529;
            font-size: 16px;
            font-weight: 500;
            min-height: 28px;
            padding: 2px 8px;
        }

        .reviewer-edit-form .field-group .input-group-prepend .input-group-text {
            font-weight: 500;
        }

        .reviewer-edit-form .input-group > .form-control,
        .reviewer-edit-form .input-group > .input-group-append > .btn {
            min-height: 28px;
            height: auto;
        }

        .reviewer-edit-form .input-group > .form-control {
            margin: 2px 4px;
            padding-top: 2px;
            padding-bottom: 2px;
            border-radius: .2rem;
            color: #212529;
            font-size: 16px;
            font-weight: 400;
        }

        .reviewer-edit-form .form-control[readonly] {
            background-color: #e9ecef;
            opacity: 1;
        }

        .reviewer-edit-form .advice-form-fields .field-group + .field-group .input-group > .input-group-prepend > .input-group-text {
            border-top-width: 0;
        }

        .reviewer-edit-form .advice-form-fields .input-group-append {
            margin: 4px;
        }

        .reviewer-edit-form .advice-form-fields .input-group-append > .btn,
        .reviewer-edit-form .advice-form-fields .field-group .input-group-prepend > .input-group-text {
            border-radius: 0;
        }

        .reviewer-edit-form .advice-form-fields .field-group .input-group-prepend > .input-group-text {
            border-left-width: 0;
        }

        .reviewer-edit-form .advice-form-fields > .field-group:first-child .input-group-prepend > .input-group-text,
        .reviewer-edit-form .advice-form-fields > .field-group:first-child .input-group > .form-control {
            border-top-width: 0;
        }

        .reviewer-edit-form .advice-form-fields > .field-group:first-child .input-group > .input-group-prepend > .input-group-text {
            border-top-left-radius: .2rem;
        }

        .reviewer-edit-form .advice-form-fields > .field-group:first-child .input-group > .form-control {
            border-top-right-radius: .2rem;
        }

        .reviewer-edit-form .advice-form-fields > .field-group:last-child .input-group > .input-group-prepend > .input-group-text {
            border-bottom-left-radius: .2rem;
        }

        .reviewer-edit-form .advice-form-fields > .field-group:last-child .input-group > .form-control {
            border-bottom-right-radius: .2rem;
        }

        .reviewer-edit-form textarea.form-control {
            min-height: 60px;
            overflow-y: hidden;
            resize: none;
        }

        .reviewer-edit-form .tax-rate-input {
            flex: 1 1 0;
            min-width: 0;
            margin: 4px !important;
            padding-left: 4px;
            padding-right: 4px;
            text-align: center;
            font-size: 14px !important;
        }

        .reviewer-edit-form select.form-control {
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='8' viewBox='0 0 12 8'%3E%3Cpath d='m1 1 5 5 5-5' fill='none' stroke='%23495057' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 11px center;
            padding-right: 1.75rem;
        }

        .reviewer-edit-form .advice-form-footer {
            display: flex;
            align-items: stretch;
            padding: 0;
            border-top: 1px solid #dee2e6;
            background-color: #f8f9fa;
        }

        .reviewer-edit-form .advice-form-footer-label {
            flex: 0 0 50%;
            align-self: stretch;
            margin: 0;
            background-color: #f8f6d8;
            border-right: 1px solid #dee2e6;
        }

        .reviewer-edit-form .advice-form-footer-actions {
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

        @media (max-width: 575.98px) {
            .reviewer-edit-form .field-label {
                flex-basis: 40%;
                min-width: 40%;
                max-width: 40%;
                width: 40%;
            }
            .reviewer-edit-form .advice-form-footer-label {
                flex-basis: 40%;
            }
            .reviewer-edit-form .advice-form-footer-actions {
                flex-basis: 60%;
            }
        }

        .reviewer-advice-details {
            width: 100%;
            max-width: 600px;
        }

        .reviewer-advice-details .advice-details-heading {
            background-color: #f7f4ed;
            border: 1px solid #d6d3ca;
            border-radius: .2rem .2rem 0 0;
            color: #212529;
            font-size: 16px;
            font-weight: 700;
            padding: 4px 8px;
        }

        .reviewer-advice-details .field-group {
            margin-bottom: 0;
        }

        .reviewer-advice-details .field-label {
            flex: 0 0 181px;
            min-width: 181px;
            max-width: 181px;
            width: 181px;
        }

        .reviewer-advice-details .field-label .input-group-text {
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 500;
            padding: 3px 8px;
        }

        .reviewer-search-form {
            margin: 0;
            max-width: 600px;
        }

        .reviewer-search-form .input-group {
            min-height: 48px;
            align-items: center;
            border: 1px solid #d6d3ca;
            background-color: #dff1f4;
            padding: 3px 0;
        }

        .reviewer-search-form .field-label {
            display: flex;
            flex: 0 0 180px;
            align-self: stretch;
            align-items: center;
            min-width: 180px;
            max-width: 180px;
            width: 180px;
            border-right: 1px solid #dee2e6;
        }

        .reviewer-search-form .input-group-text {
            background-color: transparent;
            border: 0;
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 500;
            padding: 3px 8px;
        }

        .reviewer-search-form .form-control {
            flex: 0 0 108px;
            min-width: 0;
            width: 108px;
            max-width: 108px;
            min-height: 40px;
            height: 40px;
            border-radius: .2rem 0 0 .2rem;
        }

        .reviewer-search-form .input-group.input-group-sm > .form-control {
            min-height: 40px;
            height: 40px;
        }

        .reviewer-search-form .input-group-append {
            height: 40px;
            margin-left: -1px;
        }

        .reviewer-search-button,
        .reviewer-search-button:hover,
        .reviewer-search-button:focus,
        .reviewer-search-button:active {
            min-width: 40px;
            width: 40px;
            height: 40px;
            border: 1px solid #007bff;
            border-radius: 0 .2rem .2rem 0;
            background-color: #e8f4ff;
            color: #007bff;
            font-size: 16px;
        }

        .reviewer-search-form .input-group.input-group-sm > .input-group-append > .reviewer-search-button {
            min-width: 40px;
            width: 40px;
            height: 40px;
        }

        .reviewer-advice-details .advice-details-heading + .reviewer-search-form .input-group {
            border-top-width: 0;
        }

        .reviewer-advice-details .reviewer-search-form + .field-group .input-group > * {
            border-top-width: 0;
        }

        .reviewer-advice-details .reviewer-search-form + .field-group .input-group > .input-group-prepend > .input-group-text {
            border-top-width: 0;
        }

        .reviewer-advice-details .input-group.input-group-sm > .input-group-prepend > .input-group-text,
        .reviewer-advice-details .input-group.input-group-sm > .form-control {
            min-height: 32px;
            height: auto;
        }

        .reviewer-advice-details .reviewer-search-form .input-group.input-group-sm > .input-group-prepend > .input-group-text,
        .reviewer-advice-details .reviewer-search-form .input-group.input-group-sm > .form-control {
            min-height: 40px;
        }

        .reviewer-advice-details .advice-detail-value {
            display: flex;
            align-items: center;
            min-width: 0;
            min-height: 32px;
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 500;
            padding: 3px 12px;
        }

        .reviewer-advice-details .field-group + .field-group .input-group > .input-group-prepend > .input-group-text,
        .reviewer-advice-details .field-group + .field-group .input-group > .form-control,
        .reviewer-advice-details .advice-details-heading + .field-group .input-group > .input-group-prepend > .input-group-text,
        .reviewer-advice-details .advice-details-heading + .field-group .input-group > .form-control {
            border-top-width: 0;
        }

        .reviewer-advice-details .field-group .input-group > *,
        .reviewer-advice-details .field-group .input-group-prepend > .input-group-text {
            border-radius: 0;
        }

        .reviewer-advice-details .advice-detail-value-tall {
            min-height: 72px;
        }

        .reviewer-advice-details #reviewerAdviceNumber {
            font-weight: 500;
        }

        .reviewer-advice-details #reviewerAmount {
            font-size: 16px;
            font-weight: 500;
        }

        .reviewer-advice-details .tax-rate-amount {
            color: #212529;
            font-family: inherit;
            font-size: 16px;
            font-weight: 500;
        }

        .reviewer-advice-details #reviewerStatus {
            background-color: #fff;
        }

        .reviewer-advice-details #reviewerStatus .badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
        }

        .reviewer-advice-details .field-group:last-child .input-group-prepend > .input-group-text {
            border-bottom-left-radius: .2rem;
        }

        .reviewer-advice-details .field-group:last-child .form-control {
            border-bottom-right-radius: .2rem;
        }

        @media (max-width: 575.98px) {
            .reviewer-advice-details .field-label,
            .reviewer-search-form .field-label {
                flex-basis: 40%;
                min-width: 40%;
                max-width: 40%;
                width: 40%;
            }
        }

    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<input type="hidden" id="actionToken" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" id="actionCheckNumber" value="<?= htmlspecialchars($checknumber, ENT_QUOTES, 'UTF-8') ?>">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">
                <?php render_flash_messages(); ?>
                <!-- ========================= DATATABLE ========================== -->
                    <h2 class="mb-3" style="font-size:28px;">Review Transactions</h2>
                        <div class="card reviewer-transaction-card<?= $editAdvice ? ' reviewer-edit-page-card' : '' ?>">
                            <div class="card-body">
                                <?php if ($editAdvice): ?>
                                <?php
                                $editCheckDate = !empty($editAdvice['check_date'])
                                    ? date('Y-m-d', strtotime($editAdvice['check_date']))
                                    : '';
                                $editBackUrl = 'reviewer-transactions.php' . ($checknumber !== '' ? '?' . http_build_query(['checknumber' => $checknumber]) : '');
                                ?>
                                <div class="reviewer-edit-form advice-form-container">
                                    <div class="reviewer-edit-layout">
                                      <div class="reviewer-edit-main">
                                    <div class="advice-form-heading">
                                        <span>Bank Advice</span>
                                        <a class="btn btn-light btn-sm border" href="<?= htmlspecialchars($editBackUrl, ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="fas fa-arrow-left"></i> Back
                                        </a>
                                    </div>
                                    <form method="POST" action="reviewer-transactions.php" id="editAdviceForm" class="advice-form-main">
                                        <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="advice_id" value="<?= htmlspecialchars((string) $editAdvice['advice_id'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="checknumber" value="<?= htmlspecialchars($checknumber, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="row advice-form-fields">
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Batch No</span></div>
                                                        <input type="text" class="form-control" value="<?= htmlspecialchars((string) $editAdvice['batch_id'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Bank Advice Number</span></div>
                                                        <input type="text" class="form-control" value="<?= htmlspecialchars((string) $editAdvice['bankadvicenumber'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_bank_id">Bank</label></div>
                                                        <select class="form-control" name="bank_id" id="edit_bank_id" required>
                                                            <?php foreach ($banks as $bank): ?>
                                                            <option value="<?= htmlspecialchars((string) $bank['bank_id'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) $editAdvice['bank_id'] === (string) $bank['bank_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($bank['bank_name'], ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="input-group-append">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_fund_id">Fund</label></div>
                                                        <select class="form-control" name="fund_id" id="edit_fund_id" required>
                                                            <?php foreach ($funds as $fund): ?>
                                                            <option value="<?= htmlspecialchars((string) $fund['fund_id'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) $editAdvice['fund_id'] === (string) $fund['fund_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($fund['fund_name'], ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="input-group-append">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_bank_account_id">Bank Account Number</label></div>
                                                        <select class="form-control" name="bank_account_id" id="edit_bank_account_id" required>
                                                            <option value="">-- Select Account --</option>
                                                            <?php foreach ($accounts as $account): ?>
                                                            <option value="<?= htmlspecialchars((string) $account['bankaccountnumber_id'], ENT_QUOTES, 'UTF-8') ?>"
                                                                data-bank-id="<?= htmlspecialchars((string) $account['bank_id'], ENT_QUOTES, 'UTF-8') ?>"
                                                                <?= (string) $editAdvice['bank_account_id'] === (string) $account['bankaccountnumber_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="input-group-append">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_check_number">Check Number</label></div>
                                                        <input type="text" class="form-control" name="check_number" id="edit_check_number" value="<?= htmlspecialchars((string) $editAdvice['check_number'], ENT_QUOTES, 'UTF-8') ?>" required>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_obr_account_code">OBR Account Code</label></div>
                                                        <input type="text" class="form-control" name="obraccountcode" id="edit_obr_account_code" value="<?= htmlspecialchars((string) $editAdvice['obr_account_code'], ENT_QUOTES, 'UTF-8') ?>" required>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_payee_id">Payee</label></div>
                                                        <select class="form-control" name="payee_id" id="edit_payee_id" required>
                                                            <?php foreach ($payees as $payee): ?>
                                                            <option value="<?= htmlspecialchars((string) $payee['payee_id'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) $editAdvice['payee_id'] === (string) $payee['payee_id'] ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($payee['payee'], ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="input-group-append">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_particulars">Particulars</label></div>
                                                        <textarea class="form-control" name="particulars" id="edit_particulars" rows="3" required><?= htmlspecialchars((string) $editAdvice['particulars'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_amount">Amount</label></div>
                                                        <input type="number" step="0.01" min="0" class="form-control" name="amount" id="input8" value="<?= number_format((float) $editAdvice['amount'], 2, '.', '') ?>" oninput="convertAmount()" required>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Tax Rate</span></div>
                                                        <?php foreach ([
                                                            'onepercent' => ['tax1', '1%'],
                                                            'twopercent' => ['tax2', '2%'],
                                                            'threepercent' => ['tax3', '3%'],
                                                            'fivepercent' => ['tax5', '5%'],
                                                            'tenpercent' => ['tax10', '10%'],
                                                        ] as $fieldName => [$columnName, $placeholder]): ?>
                                                        <input type="text" inputmode="decimal" class="form-control text-center tax-rate-input" name="<?= $fieldName ?>" value="<?= (float) ($editAdvice[$columnName] ?? 0) == 0.0 ? '' : htmlspecialchars((string) $editAdvice[$columnName], ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= $placeholder ?>" aria-label="<?= $placeholder ?> tax amount">
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_voucher_no">Voucher Number</label></div>
                                                        <input type="text" class="form-control" name="voucher_no" id="edit_voucher_no" value="<?= htmlspecialchars((string) $editAdvice['voucher_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="edit_check_date">Check Date</label></div>
                                                        <input type="date" class="form-control" name="checkdate" id="edit_check_date" value="<?= htmlspecialchars($editCheckDate, ENT_QUOTES, 'UTF-8') ?>" required>
                                                    </div>
                                                </div>
                                                <div class="field-group">
                                                    <div class="input-group input-group-sm">
                                                        <div class="input-group-prepend text-dark field-label"><label class="input-group-text" for="input17">Amount in Words</label></div>
                                                        <input type="text" class="form-control" id="input17" readonly>
                                                    </div>
                                                </div>
                                        </div>
                                        <div class="advice-form-footer">
                                            <div class="advice-form-footer-label" aria-hidden="true"></div>
                                            <div class="advice-form-footer-actions">
                                                <button type="submit" name="btnUpdate" class="btn btn-info btn-sm">
                                                    <i class="fas fa-sync-alt mr-1"></i> Update
                                                </button>
                                                <button type="reset" class="btn btn-secondary btn-sm">
                                                    <i class="fas fa-redo mr-1"></i> Reset
                                                </button>
                                                <a class="btn btn-light btn-sm border" href="<?= htmlspecialchars($editBackUrl, ENT_QUOTES, 'UTF-8') ?>">Close</a>
                                            </div>
                                        </div>
                                    </form>
                                      </div>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="table-responsive">
                                    <?php if ($didSearch && count($result3) === 1): ?>
                                        <?php $row = $result3[0]; ?>
                                        <?php
                                        $statusDisplay = $row['status'];
                                        $statusBadgeClasses = [
                                            'Pending-Encoder' => 'badge-warning',
                                            'Returned to Encoder' => 'badge-warning',
                                            'Forwarded for Review' => 'badge-info',
                                            'Pending-Reviewer' => 'badge-warning',
                                            'Forwarded for Approval' => 'badge-primary',
                                            'Pending-Approval' => 'badge-warning',
                                            'Approved' => 'badge-success',
                                            'Disapproved' => 'badge-danger',
                                            'Rejected' => 'badge-danger',
                                        ];
                                        $statusBadgeClass = $statusBadgeClasses[$statusDisplay] ?? 'badge-secondary';
                                        ?>
                                        <div class="reviewer-advice-details">
                                            <div class="advice-details-heading">Advice Details</div>
                                            <form method="GET" action="reviewer-transactions.php" id="searchForm" class="reviewer-search-form">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Check No.</span></div>
                                                    <input type="text" name="checknumber" aria-label="Search by check number"
                                                           value="<?= htmlspecialchars($checknumber) ?>"
                                                           autocomplete="off" class="form-control">
                                                    <div class="input-group-append">
                                                        <button type="submit" class="btn reviewer-search-button" name="btnSearch" id="btnSearch" aria-label="Search by check number" title="Search by check number">
                                                            <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Advice ID</span></div>
                                                    <div class="form-control advice-detail-value">
                                                        <div class="advice-detail-inline">
                                                            <a class="advice-detail-link" href="transactionnew-history.php?advice_id=<?= urlencode($row['advice_id']) ?>"><?= htmlspecialchars($row['advice_id']) ?></a>
                                                            <div class="advice-detail-actions">
                                                                <?php if ($row['status'] === 'Forwarded for Review'): ?>
                                                                <button type="button" class="btn btn-success btn-sm py-0 px-1"
                                                                    data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                                    onclick="receiveTransaction(this)">
                                                                    <i class="fas fa-hand-holding mr-1"></i> Receive
                                                                </button>
                                                                <?php endif; ?>
                                                                <?php if ($row['status'] === 'Pending-Reviewer'): ?>
                                                                <a class="btn btn-danger btn-sm py-0 px-1"
                                                                    href="<?= htmlspecialchars('reviewer-transactions.php?' . http_build_query(['edit_id' => $row['advice_id'], 'checknumber' => $checknumber]), ENT_QUOTES, 'UTF-8') ?>">
                                                                    <i class="fas fa-edit"></i> Edit
                                                                </a>
                                                                <button type="button" class="btn btn-primary btn-sm py-0 px-1"
                                                                    data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                                    onclick="forwardTransaction(this)">
                                                                    <i class="fas fa-paper-plane"></i> Forward
                                                                </button>
                                                                <?php endif; ?>
                                                                <?php if ($row['status'] === 'Forwarded for Approval'): ?>
                                                                <button type="button" class="btn btn-warning btn-sm py-0 px-1"
                                                                    data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                                    onclick="cancelTransaction(this)">
                                                                    <i class="fas fa-ban"></i> Cancel
                                                                </button>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php
                                            $adviceDetails = [
                                                'Batch No' => $row['batch_id'],
                                                'Advice No' => $row['bankadvicenumber'],
                                                'Bank' => $row['bank_name'],
                                                'Fund' => $row['fund_name'],
                                                'Bank Account No' => $row['account_number'],
                                                'Check No' => $row['check_number'],
                                                'OBR Account Code' => $row['obr_account_code'],
                                                'Payee' => $row['payee'],
                                                'Particulars' => $row['particulars'],
                                                'Amount' => number_format($row['amount'], 2),
                                                'Tax Rate' => null,
                                                'Voucher No' => $row['voucher_no'],
                                                'Check Date' => !empty($row['check_date']) ? date('M j, Y', strtotime($row['check_date'])) : '',
                                                'Created by' => $row['first_name'],
                                                'Date Advice' => date('M d, Y g:i a', strtotime($row['advice_date'])),
                                                'Status' => $statusDisplay,
                                            ];
                                            foreach ($adviceDetails as $label => $value):
                                                $valueId = [
                                                    'Advice Number' => 'reviewerAdviceNumber',
                                                    'Amount' => 'reviewerAmount',
                                                    'Status' => 'reviewerStatus',
                                                ][$label] ?? '';
                                                $valueClass = $label === 'Particulars' ? ' advice-detail-value-tall' : '';
                                            ?>
                                            <?php if ($label === 'Tax Rate'): ?>
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text">Tax Rate</span></div>
                                                    <div class="form-control advice-detail-value tax-rate-value">
                                                        <?php
                                                        $taxRates = [
                                                            ['rate' => '1%', 'amount' => (float) ($row['tax1'] ?? 0)],
                                                            ['rate' => '2%', 'amount' => (float) ($row['tax2'] ?? 0)],
                                                            ['rate' => '3%', 'amount' => (float) ($row['tax3'] ?? 0)],
                                                            ['rate' => '5%', 'amount' => (float) ($row['tax5'] ?? 0)],
                                                            ['rate' => '10%', 'amount' => (float) ($row['tax10'] ?? 0)],
                                                        ];
                                                        ?>
                                                        <?php foreach ($taxRates as $taxRate): ?>
                                                            <span class="tax-rate-item"><span class="badge tax-rate-badge tax-rate-<?= (int) rtrim($taxRate['rate'], '%') ?> <?= $taxRate['amount'] > 0 ? 'is-active' : '' ?>"><?= htmlspecialchars($taxRate['rate']) ?></span><span class="tax-rate-amount <?= $taxRate['amount'] == 0.0 ? 'is-zero' : '' ?>"><?= number_format($taxRate['amount'], 2) ?></span></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php else: ?>
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text"><?= htmlspecialchars($label) ?></span></div>
                                                    <div class="form-control advice-detail-value<?= $valueClass ?>"<?= $valueId !== '' ? ' id="' . $valueId . '"' : '' ?>><?= $label === 'Status'
                                                        ? '<span class="badge ' . $statusBadgeClass . '">' . htmlspecialchars($statusDisplay, ENT_QUOTES, 'UTF-8') . '</span>'
                                                        : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></div>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif (!$didSearch || empty($result3)): ?>
                                        <div class="reviewer-advice-details">
                                            <div class="advice-details-heading">Advice Details</div>
                                            <form method="GET" action="reviewer-transactions.php" id="searchForm" class="reviewer-search-form">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text">ID:</span></div>
                                                    <input type="text" name="checknumber" aria-label="Search by check number"
                                                           value="<?= htmlspecialchars($checknumber) ?>"
                                                           autocomplete="off" class="form-control">
                                                    <div class="input-group-append">
                                                        <button type="submit" class="btn reviewer-search-button" name="btnSearch" id="btnSearch" aria-label="Search by check number" title="Search by check number">
                                                            <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                            <?php foreach (['Advice ID', 'Batch No', 'Advice No', 'Bank', 'Fund', 'Bank Account No', 'Check No', 'OBR Account Code', 'Payee', 'Particulars', 'Amount', 'Tax Rate', 'Voucher No', 'Check Date', 'Created by', 'Date Advice', 'Status'] as $label): ?>
                                            <div class="field-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark field-label"><span class="input-group-text"><?= $label ?></span></div>
                                                    <div class="form-control advice-detail-value<?= $label === 'Particulars' ? ' advice-detail-value-tall' : '' ?>"></div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                    <form method="GET" action="reviewer-transactions.php" id="searchForm" class="reviewer-search-form mb-2">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark field-label"><span class="input-group-text">ID:</span></div>
                                            <input type="text" name="checknumber" aria-label="Search by check number"
                                                   value="<?= htmlspecialchars($checknumber) ?>"
                                                   autocomplete="off" class="form-control">
                                            <div class="input-group-append">
                                                <button type="submit" class="btn reviewer-search-button" name="btnSearch" id="btnSearch" aria-label="Search by check number" title="Search by check number">
                                                    <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                    <table id="transactionTable" class="table table-bordered table-striped table-hover table-sm mb-0 align-middle text-nowrap">
                                        <thead class="align-middle text-start" style="background-color:#f3f0df; color:#334155;">
                                            <tr>
                                                <th class="fw-bold">Advice ID</th>
                                                <th class="fw-bold">Advice Number</th>
                                                <th class="fw-bold">Bank | Fund | Bank Acct No</th>
                                                <th class="fw-bold">Check No</th>
                                                <th class="fw-bold">OBR Acct Code</th>
                                                <th class="fw-bold">Payee | Particulars</th>
                                                <th class="fw-bold">Amount</th>
                                                <th class="fw-bold">Tax Rate</th>
                                                <th class="fw-bold">Voucher No</th>
                                                <th class="fw-bold">Check Date</th>
                                                <th class="fw-bold">Created by | Date Advice</th>
                                                <th class="fw-bold">Status</th>

                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($result3)): ?>
                                                <tr>
                                                    <td colspan="12" class="text-center text-muted py-4">
                                                        No transactions found for "<?= htmlspecialchars($checknumber) ?>".
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                            <?php foreach ($result3 as $row): ?>
                                                <tr>
                                                    <td>
                                                        <a href="transactionnew-history.php?advice_id=<?= urlencode($row['advice_id']) ?>">
                                                        <?= htmlspecialchars($row['advice_id']) ?>
                                                        </a><br>
                                                        <?php if ($row['status'] === 'Forwarded for Review'): ?>
                                                        <button type="button" class="btn btn-success btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            onclick="receiveTransaction(this)">
                                                            <i class="fas fa-hand-holding mr-1"></i> Receive
                                                        </button>
                                                        <?php endif; ?>
                                                        <?php if ($row['status'] === 'Pending-Reviewer'): ?>
                                                        <a class="btn btn-danger btn-sm py-0 px-1"
                                                            href="<?= htmlspecialchars('reviewer-transactions.php?' . http_build_query(['edit_id' => $row['advice_id'], 'checknumber' => $checknumber]), ENT_QUOTES, 'UTF-8') ?>">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </a><br>
                                                        <button type="button" class="btn btn-primary btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            onclick="forwardTransaction(this)">
                                                            <i class="fas fa-paper-plane"></i> Forward
                                                        </button>
                                                        <?php endif; ?>
                                                        <?php if ($row['status'] === 'Forwarded for Approval'): ?>
                                                        <button type="button" class="btn btn-warning btn-sm py-0 px-1"
                                                            data-advice-id="<?= htmlspecialchars($row['advice_id']) ?>"
                                                            onclick="cancelTransaction(this)">
                                                            <i class="fas fa-ban"></i> Cancel
                                                        </button>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['bankadvicenumber']) ?></td>
                                                    <td>
                                                        <span class="fw-semibold"><?= htmlspecialchars($row['bank_name']) ?></span><br>
                                                        <em class="fst-italic"><?= htmlspecialchars($row['fund_name']) ?></em><br>
                                                        <em class="fst-italic"><?= htmlspecialchars($row['account_number']) ?></em>
                                                    </td>
                                                    <td>
                                                            <?= htmlspecialchars($row['check_number']) ?>
                                                        </a>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['obr_account_code']) ?></td>
                                                    <td>
                                                        <span class="fw-semibold"><?= htmlspecialchars($row['payee']) ?></span><br>
                                                        <em class="fst-italic"><?= htmlspecialchars($row['particulars']) ?></em>
                                                    </td>
                                                    <td><?= number_format($row['amount'], 2) ?></td>
                                                    <td>
                                                        <small><span class="badge bg-secondary rounded-pill">1%</span></small>
                                                        <?= number_format((float) ($row['tax1'] ?? 0), 2) ?><br>

                                                        <small><span class="bbadge bg-secondary rounded-pill">2%</span></small>
                                                        <?= number_format((float) ($row['tax2'] ?? 0), 2) ?><br>

                                                        <small><span class="badge bg-secondary rounded-pill">3%</span></small>
                                                        <?= number_format((float) ($row['tax3'] ?? 0), 2) ?><br>

                                                        <small><span class="badge bg-secondary rounded-pill">5%</span></small>
                                                        <?= number_format((float) ($row['tax5'] ?? 0), 2) ?><br>

                                                        <small><span class="badge bg-secondary rounded-pill">10%</span></small>
                                                        <?= number_format((float) ($row['tax10'] ?? 0), 2) ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['voucher_no']) ?></td>
                                                    <td><?= !empty($row['check_date']) ? date('m/d/Y', strtotime($row['check_date'])) : '' ?></td>
                                                    <td>
                                                        <?= htmlspecialchars($row['first_name']) ?> on <br>
                                                        <?= date('M d, Y g:i a', strtotime($row['advice_date'])) ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                            $status = $row['status'] ?? '';
                                                            $statusClasses = [
                                                                'Pending-Encoder' => 'badge-warning',
                                                                'Returned to Encoder' => 'badge-warning',
                                                                'Forwarded for Review' => 'badge-info',
                                                                'Pending-Reviewer' => 'badge-warning',
                                                                'Forwarded for Approval' => 'badge-primary',
                                                                'Pending-Approval' => 'badge-warning',
                                                                'Approved' => 'badge-success',
                                                                'Disapproved' => 'badge-danger',
                                                                'Rejected' => 'badge-danger',
                                                            ];
                                                            $statusClass = $statusClasses[$status] ?? 'badge-secondary';
                                                        ?>
                                                        <span class="badge transaction-table-status-badge <?= $statusClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                <!-- ======================= /DATATABLE ============================ -->
            </div>
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->

    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<div class="modal fade" id="reviewerActionConfirmModal" tabindex="-1" role="dialog" aria-labelledby="reviewerActionConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="font-family:'Poppins',sans-serif;">
            <div class="modal-header">
                <h5 class="modal-title" id="reviewerActionConfirmTitle">Confirm Action</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p id="reviewerActionConfirmMessage" class="mb-0"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="reviewerActionConfirmButton">Confirm</button>
            </div>
        </div>
    </div>
</div>
    <script src="../../assets/js/convertamount.js"></script>
<script>
let reviewerActionConfirmCallback = null;

function showReviewerActionConfirm(title, message, confirmLabel, callback) {
    document.getElementById('reviewerActionConfirmTitle').textContent = title;
    document.getElementById('reviewerActionConfirmMessage').textContent = message;
    document.getElementById('reviewerActionConfirmButton').textContent = confirmLabel;
    reviewerActionConfirmCallback = callback;
    $('#reviewerActionConfirmModal').modal('show');
}

document.getElementById('reviewerActionConfirmButton').addEventListener('click', function() {
    $('#reviewerActionConfirmModal').modal('hide');
    if (typeof reviewerActionConfirmCallback === 'function') {
        reviewerActionConfirmCallback();
    }
    reviewerActionConfirmCallback = null;
});

function receiveTransaction(btn) {
    showReviewerActionConfirm('Receive Transaction', 'Receive this transaction?', 'Receive', function() {
        const adviceId = btn.getAttribute('data-advice-id');
        const token = document.getElementById('actionToken').value;
        const checknumber = document.getElementById('actionCheckNumber').value;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'reviewer-transactions.php';

        const fields = { token: token, advice_id: adviceId, checknumber: checknumber, btnReceive: '1' };
        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
    });
}

function forwardTransaction(btn) {
    showReviewerActionConfirm('Forward Transaction', 'Forward this transaction to Approver?', 'Forward', function() {
        const adviceId = btn.getAttribute('data-advice-id');
        const token = document.getElementById('actionToken').value;
        const checknumber = document.getElementById('actionCheckNumber').value;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'reviewer-transactions.php';

        const fields = { token: token, advice_id: adviceId, checknumber: checknumber, btnForward: '1' };
        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
    });
}

function cancelTransaction(btn) {
    showReviewerActionConfirm('Cancel Forwarding', 'Cancel forwarding to Approver?', 'Cancel Forwarding', function() {
        const adviceId = btn.getAttribute('data-advice-id');
        const token = document.getElementById('actionToken').value;
        const checknumber = document.getElementById('actionCheckNumber').value;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'reviewer-transactions.php';

        const fields = { token: token, advice_id: adviceId, checknumber: checknumber, btnCancel: '1' };
        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
    });
}

function filterAccountsByBank(selectedBankId) {
    const bankAccountSelect = document.getElementById('edit_bank_account_id');
    if (!bankAccountSelect) return;
    const options = bankAccountSelect.querySelectorAll('option');

    options.forEach(opt => {
        if (opt.value === '') {
            opt.hidden = false;
            return;
        }
        const optBankId = opt.getAttribute('data-bank-id');
        opt.hidden = String(optBankId) !== String(selectedBankId);
    });

    const currentOpt = bankAccountSelect.selectedOptions[0];
    const currentBelongs = currentOpt && currentOpt.getAttribute('data-bank-id') === String(selectedBankId);
    if (!currentBelongs) {
        bankAccountSelect.value = '';
    }
}

const editBankSelect = document.getElementById('edit_bank_id');
if (editBankSelect) {
    editBankSelect.addEventListener('change', function () {
        filterAccountsByBank(this.value);
    });
    filterAccountsByBank(editBankSelect.value);
}

const editAdviceForm = document.getElementById('editAdviceForm');
const particularsTextarea = document.getElementById('edit_particulars');
function resizeParticularsTextarea() {
    if (!particularsTextarea) return;
    particularsTextarea.style.height = 'auto';
    particularsTextarea.style.height = Math.max(particularsTextarea.scrollHeight, 60) + 'px';
}

if (particularsTextarea) {
    particularsTextarea.addEventListener('input', resizeParticularsTextarea);
    window.addEventListener('resize', resizeParticularsTextarea);
    resizeParticularsTextarea();
}

if (editAdviceForm) {
    convertAmount();
    editAdviceForm.addEventListener('reset', function () {
        window.setTimeout(function () {
            convertAmount();
            filterAccountsByBank(editBankSelect.value);
            resizeParticularsTextarea();
        }, 0);
    });
}
</script>
<?php js(); ?>
</body>
</html>
