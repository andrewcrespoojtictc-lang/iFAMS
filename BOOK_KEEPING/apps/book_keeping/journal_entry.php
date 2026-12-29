<?php
include "../../system.php";
require_once "db.php";
require_once "flash_message.php";

$current_page       = "journal-entry";
$current_section    = "journal-entry";

// Ensure the form and submission use the same CSRF token.
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

// Check-number lookup for approved bank advice records.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'lookup_bank_advice') {
    header('Content-Type: application/json; charset=utf-8');
    $checkNo = trim((string) ($_GET['check_no'] ?? ''));
    if ($checkNo === '') {
        echo json_encode(['status' => 'not_found', 'message' => 'Enter a check number to search.']);
        exit;
    }

    try {
        $lookup = $pdo->prepare("
            SELECT ba.advice_id, ba.check_number, ba.particulars, ba.amount, ba.status,
                   ba.tax1, ba.tax2, ba.tax3, ba.tax5, ba.tax10, f.fund_name
            FROM ada_bankadvice ba
            LEFT JOIN ada_fund f ON f.fund_id = ba.fund_id
            WHERE btrim(ba.check_number) = :check_no
            LIMIT 1
        ");
        $lookup->execute([':check_no' => $checkNo]);
        $advice = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$advice) {
            echo json_encode(['status' => 'not_found', 'message' => 'No bank advice was found for that check number.']);
            exit;
        }
        if ($advice['status'] !== 'Approved') {
            echo json_encode(['status' => 'not_approved', 'message' => 'This bank advice is not approved.']);
            exit;
        }

        $recorded = $pdo->prepare('SELECT 1 FROM bk_journal_entries WHERE source_advice_id = :advice_id LIMIT 1');
        $recorded->execute([':advice_id' => $advice['advice_id']]);
        if ($recorded->fetchColumn()) {
            echo json_encode(['status' => 'already_recorded', 'message' => 'This bank advice has already been recorded in a journal entry.']);
            exit;
        }

        $taxes = [];
        foreach ([1, 2, 3, 5, 10] as $rate) {
            $amount = (float) ($advice['tax' . $rate] ?? 0);
            if ($amount != 0.0) {
                $taxes[] = $rate . '% — ₱' . number_format($amount, 2, '.', ',');
            }
        }
        $particulars = (string) ($advice['particulars'] ?? '');
        if ($advice['amount'] !== null && $advice['amount'] !== '') {
            $particulars .= ($particulars === '' ? '' : "\n") . 'Amount: ₱' . number_format((float) $advice['amount'], 2, '.', ',');
        }
        if ($taxes) {
            $particulars .= ($particulars === '' ? '' : "\n") . 'Tax Rate: ' . implode(', ', $taxes);
        }
        echo json_encode([
            'status' => 'found',
            'advice_id' => (int) $advice['advice_id'],
            'check_no' => (string) $advice['check_number'],
            'particulars' => $particulars,
            'fund' => (string) ($advice['fund_name'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        error_log('Bank advice lookup failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Unable to search bank advice right now.']);
    }
    exit;
}

// =====================================================
// Handle Add Journal Entry submission
// =====================================================
// NOTE: adjust "$pdo" below to whatever your system.php actually exposes
// (e.g. $conn, $db, $pdo). This assumes a PDO connection object.

$reopen_modal = false; // used to re-open the modal automatically if validation/db fails

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnsave'])) {

    // basic CSRF/token check - adjust to match your system.php implementation
    if (!isset($_POST['token']) || $_POST['token'] !== ($_SESSION['token'] ?? '')) {
        $_SESSION['flash_error'] = "Invalid session token. Please reload the page and try again.";
        $_SESSION['reopen_modal'] = true;
    } else {
        $entry_date   = trim($_POST['entry_date'] ?? '');
        // Always assign the reference on the server; browser input is ignored.
        $reference_no = '';
        $description  = isset($_POST['description']) && is_string($_POST['description']) ? $_POST['description'] : '';
        $source_advice_id = filter_var($_POST['source_advice_id'] ?? null, FILTER_VALIDATE_INT);
        $source_check_no = trim((string) ($_POST['source_check_no'] ?? ''));
        $fund         = trim($_POST['fund'] ?? '');
        $transaction_type = trim($_POST['transaction_type'] ?? '');

        // Line items come in as parallel arrays
        $line_accounts = $_POST['line_account'] ?? [];
        $line_debits   = $_POST['line_debit'] ?? [];
        $line_credits  = $_POST['line_credit'] ?? [];
        $line_memos    = $_POST['line_memo'] ?? [];

        // Supporting Documents tab fields (parallel arrays, one row per document)
        $doc_dates   = $_POST['doc_date'] ?? [];
        $doc_types   = $_POST['doc_type'] ?? [];
        $doc_numbers = $_POST['doc_number'] ?? [];

        if ($entry_date === '' || $fund === '' || $transaction_type === '') {
        $_SESSION['flash_error'] = "Date, Fund, and Transaction Type are required.";
        $_SESSION['reopen_modal'] = true;
        } else {
            // Build clean line list, dropping fully-empty rows
            $lines        = [];
            $total_debit  = 0.0;
            $total_credit = 0.0;

            foreach ($line_accounts as $i => $acct) {
                $acct   = trim($acct);
                $debit  = isset($line_debits[$i])  ? (float) $line_debits[$i]  : 0.0;
                $credit = isset($line_credits[$i]) ? (float) $line_credits[$i] : 0.0;
                $memo   = trim($line_memos[$i] ?? '');

                if ($acct === '' && $debit == 0 && $credit == 0) {
                    continue; // skip blank row
                }

                $lines[] = [
                    'account_code' => $acct,
                    'debit'        => $debit,
                    'credit'       => $credit,
                    'memo'         => $memo,
                ];

                $total_debit  += $debit;
                $total_credit += $credit;
            }

            // Build clean supporting-docs list, dropping fully-empty rows
            $docs = [];
            foreach ($doc_dates as $i => $d) {
                $d_date = trim($d);
                $d_type = trim($doc_types[$i] ?? '');
                $d_num  = trim($doc_numbers[$i] ?? '');

                if ($d_date === '' && $d_type === '' && $d_num === '') {
                    continue; // skip blank row
                }

                $docs[] = [
                    'doc_date'   => $d_date !== '' ? $d_date : null,
                    'doc_type'   => $d_type,
                    'doc_number' => $d_num,
                ];
            }

            if (count($lines) < 2) {
                $_SESSION['flash_error'] = "A journal entry needs at least two lines (one debit, one credit).";
                $_SESSION['reopen_modal'] = true;
            } else {
                $invalid_line = false;
                foreach ($lines as $l) {
                    $is_debit_only  = $l['debit']  > 0 && $l['credit'] == 0;
                    $is_credit_only = $l['credit'] > 0 && $l['debit']  == 0;
                    if ($l['account_code'] === '' || (!$is_debit_only && !$is_credit_only)) {
                        $invalid_line = true;
                        break;
                    }
                }

                if ($invalid_line) {
                    $_SESSION['flash_error'] = "Each line needs an account and an amount in either Debit or Credit (not both).";
                    $_SESSION['reopen_modal'] = true;
                } elseif (round($total_debit, 2) !== round($total_credit, 2)) {
                    $_SESSION['flash_error'] = "Total Debit (" . number_format($total_debit, 2) . ") must equal Total Credit (" . number_format($total_credit, 2) . ").";
                    $_SESSION['reopen_modal'] = true;
                } else {
                    try {
                        $pdo->beginTransaction();

                        if ($source_advice_id !== false && $source_advice_id !== null) {
                            $adviceCheck = $pdo->prepare("SELECT check_number, status FROM ada_bankadvice WHERE advice_id = :advice_id FOR SHARE");
                            $adviceCheck->execute([':advice_id' => $source_advice_id]);
                            $sourceAdvice = $adviceCheck->fetch(PDO::FETCH_ASSOC);
                            if (!$sourceAdvice || $sourceAdvice['status'] !== 'Approved' || trim((string) $sourceAdvice['check_number']) !== $source_check_no) {
                                throw new DomainException('The selected bank advice is no longer approved or does not match the check number. Search again.');
                            }
                            $duplicateAdvice = $pdo->prepare('SELECT 1 FROM bk_journal_entries WHERE source_advice_id = :advice_id LIMIT 1');
                            $duplicateAdvice->execute([':advice_id' => $source_advice_id]);
                            if ($duplicateAdvice->fetchColumn()) {
                                throw new DomainException('This bank advice has already been recorded in a journal entry.');
                            }
                        } else {
                            $source_advice_id = null;
                            $source_check_no = null;
                        }

                        $reference_year = (int) substr($entry_date, 0, 4);
                        // Seed from legacy references once; the row lock serializes saves per year.
                        $seed = $pdo->prepare("
                            INSERT INTO bk_journal_entry_ref_counters (year, last_number)
                            SELECT :year, COALESCE(MAX(substring(reference_no from 10)::integer), 0)
                            FROM bk_journal_entries
                            WHERE reference_no ~ :pattern
                            ON CONFLICT (year) DO NOTHING
                        ");
                        $seed->execute([':year' => $reference_year, ':pattern' => '^JEV-' . $reference_year . '-[0-9]{4}$']);
                        $lockCounter = $pdo->prepare("SELECT last_number FROM bk_journal_entry_ref_counters WHERE year = :year FOR UPDATE");
                        $lockCounter->execute([':year' => $reference_year]);
                        $nextNumber = (int) $lockCounter->fetchColumn() + 1;
                        $reference_no = sprintf('JEV-%04d-%04d', $reference_year, $nextNumber);
                        $advanceCounter = $pdo->prepare("UPDATE bk_journal_entry_ref_counters SET last_number = :number WHERE year = :year");
                        $advanceCounter->execute([':number' => $nextNumber, ':year' => $reference_year]);

                        $insertHeader = $pdo->prepare("
                        INSERT INTO bk_journal_entries (entry_date, reference_no, description, fund, transaction_type, total_debit, total_credit, status, source_advice_id, check_no)
                        VALUES (:entry_date, :reference_no, :description, :fund, :transaction_type, :total_debit, :total_credit, 'For Review', :source_advice_id, :check_no)
                        ");
                        $insertHeader->execute([
                        ':entry_date'   => $entry_date,
                        ':reference_no' => $reference_no,
                        ':description'  => $description,
                        ':fund'         => $fund,
                        ':transaction_type' => $transaction_type,
                        ':total_debit'  => $total_debit,
                        ':total_credit' => $total_credit,
                        ':source_advice_id' => $source_advice_id,
                        ':check_no' => $source_check_no,
                        ]);

                            $entry_id = $pdo->lastInsertId();

                            $insertLine = $pdo->prepare("
                                INSERT INTO bk_journal_entry_details (entry_id, account_code, debit, credit, line_memo)
                                VALUES (:entry_id, :account_code, :debit, :credit, :memo)
                            ");

                            foreach ($lines as $l) {
                                $insertLine->execute([
                                    ':entry_id'     => $entry_id,
                                    ':account_code' => $l['account_code'],
                                    ':debit'        => $l['debit'],
                                    ':credit'       => $l['credit'],
                                    ':memo'         => $l['memo'],
                                ]);
                            }

                            // Supporting documents (one row per doc, only rows with data)
                            if (!empty($docs)) {
                                $insertDoc = $pdo->prepare("
                                    INSERT INTO bk_journal_supporting_docs (entry_id, doc_date, doc_type, doc_number)
                                    VALUES (:entry_id, :doc_date, :doc_type, :doc_number)
                                ");
                                foreach ($docs as $doc) {
                                    $insertDoc->execute([
                                        ':entry_id'   => $entry_id,
                                        ':doc_date'   => $doc['doc_date'],
                                        ':doc_type'   => $doc['doc_type'],
                                        ':doc_number' => $doc['doc_number'],
                                    ]);
                                }
                            }

                            $pdo->commit();
                            $_SESSION['flash_success'] = "Journal entry \"$reference_no\" was submitted for review.";
                    } catch (DomainException $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $_SESSION['flash_error'] = $e->getMessage();
                        $_SESSION['reopen_modal'] = true;
                    } catch (PDOException $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        error_log('Journal entry save failed: ' . $e->getMessage());
                        $_SESSION['flash_error'] = $e->getCode() === '23505'
                            ? 'This bank advice or reference number has already been recorded.'
                            : 'Database error: unable to save journal entry.';
                        $_SESSION['reopen_modal'] = true;
                    }
                }
            }
        }
    }

    // Redirect (POST/redirect/GET) so refreshing the page doesn't resubmit the form,
    // and the flash message is picked up on the next load.
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Pull the "reopen modal" flag (set only when the save attempt failed)
if (!empty($_SESSION['reopen_modal'])) {
    $reopen_modal = true;
    unset($_SESSION['reopen_modal']);
}

// =====================================================
// Fetch accounts for the line-item dropdown (with parent_code
// so we can render them as an indented tree: parent, then its
// sub-accounts indented underneath, recursively).
// =====================================================
$accounts        = [];
$accountsByParent = []; // parent_code (or '' for top-level) => list of accounts

try {
    $stmt = $pdo->query("
        SELECT account_code, account_name, parent_code
        FROM bk_accounts
        WHERE status = 'Active'
        ORDER BY account_code ASC
    ");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($accounts as $a) {
        $key = $a['parent_code'] ?? '';
        $accountsByParent[$key][] = $a;
    }
} catch (PDOException $e) {
    if (empty($_SESSION['flash_error'])) {
        $_SESSION['flash_error'] = "Unable to load accounts.";
    }
    // error_log($e->getMessage());
}

/**
 * Recursively render the collapsible account tree used inside the custom
 * "Account" picker dropdown. Sub-accounts are rendered but start hidden
 * (d-none) — they only appear once their parent's folder icon is clicked.
 * Any account (parent or leaf) can be picked, not just leaves.
 */
function render_account_tree_items(array $accountsByParent, string $parentKey = '', int $depth = 0): void
{
    if (empty($accountsByParent[$parentKey])) {
        return;
    }

    foreach ($accountsByParent[$parentKey] as $a) {
        $isSub    = $depth > 0;
        $hasKids  = !empty($accountsByParent[$a['account_code']]);
        $indentPx = $depth * 16;
        $code     = htmlspecialchars($a['account_code']);
        $name     = htmlspecialchars($a['account_name']);
        $label    = htmlspecialchars($a['account_code'] . ' - ' . $a['account_name']);
        ?>
        <li class="account-item <?= $isSub ? 'account-subitem d-none' : '' ?>"
            data-parent="<?= $isSub ? htmlspecialchars($parentKey) : '' ?>"
            data-code="<?= htmlspecialchars($a['account_code']) ?>"
            data-search="<?= strtolower($code . ' ' . $name) ?>">
            <div class="d-flex align-items-center account-item-row" style="padding-left: <?= 12 + $indentPx ?>px;">
                <?php if ($hasKids): ?>
                    <i class="fas fa-caret-right toggle-folder mr-2" data-target="<?= htmlspecialchars($a['account_code']) ?>"></i>
                <?php else: ?>
                    <span class="account-tree-leaf-spacer mr-2">&bull;</span>
                <?php endif; ?>
                <span class="account-option-label-wrap flex-grow-1" data-code="<?= htmlspecialchars($a['account_code']) ?>" data-label="<?= $label ?>">
                    <span class="account-option-code"><?= $code ?></span>
                    <span class="account-option-label"><?= $name ?></span>
                </span>
            </div>
        </li>
        <?php
        render_account_tree_items($accountsByParent, $a['account_code'], $depth + 1);
    }
}

// =====================================================
// Fetch all journal entries + their lines for display
// =====================================================
$entries = [];
try {
    $stmt = $pdo->query("
        SELECT
            je.entry_id, je.fund, je.entry_date, je.reference_no, je.description,
            je.total_debit, je.total_credit, je.status,
            jed.account_code, a.account_name, jed.debit, jed.credit, jed.line_memo
        FROM bk_journal_entries je
        LEFT JOIN bk_journal_entry_details jed ON jed.entry_id = je.entry_id
        LEFT JOIN bk_accounts a ON a.account_code = jed.account_code
        ORDER BY je.entry_date DESC, je.entry_id DESC, jed.detail_id ASC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group flat rows into entries with nested lines
    foreach ($rows as $row) {
        $eid = $row['entry_id'];
        if (!isset($entries[$eid])) {
            $entries[$eid] = [
                'entry_id'     => $row['entry_id'],
                'fund'         => $row['fund'],
                'entry_date'   => $row['entry_date'],
                'reference_no' => $row['reference_no'],
                'description'  => $row['description'],
                'total_debit'  => $row['total_debit'],
                'total_credit' => $row['total_credit'],
                'status'       => $row['status'],
                'lines'        => [],
            ];
        }
        if ($row['account_code'] !== null) {
            $entries[$eid]['lines'][] = [
                'account_code' => $row['account_code'],
                'account_name' => $row['account_name'],
                'debit'        => $row['debit'],
                'credit'       => $row['credit'],
                'memo'         => $row['line_memo'],
            ];
        }
    }
} catch (PDOException $e) {
    if (empty($_SESSION['flash_error'])) {
        $_SESSION['flash_error'] = "Unable to load journal entries.";
    }
    // error_log($e->getMessage());
}
// Display-only preview. Allocation happens under the year counter lock on save.
$previewYear = (int) date('Y');
$previewNumber = 1;
try {
    $previewStmt = $pdo->prepare("
        SELECT GREATEST(
            COALESCE((SELECT last_number FROM bk_journal_entry_ref_counters WHERE year = :year), 0),
            COALESCE((SELECT MAX(substring(reference_no from 10)::integer)
                      FROM bk_journal_entries WHERE reference_no ~ :pattern), 0)
        ) + 1
    ");
    $previewStmt->execute([':year' => $previewYear, ':pattern' => '^JEV-' . $previewYear . '-[0-9]{4}$']);
    $previewNumber = (int) $previewStmt->fetchColumn();
} catch (PDOException $e) {
    error_log('Journal reference preview failed: ' . $e->getMessage());
}
$referencePreview = sprintf('JEV-%04d-%04d', $previewYear, $previewNumber);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Journal Entry</title>
    <?php head(); ?>
    <style>
        /* ===== Compact, refined form styling for the Journal Entry modal ===== */
        #journalModal .modal-content { font-size: 0.82rem; }

        #journalModal .modal-header {
            padding: 0.75rem 1.25rem;
        }
        #journalModal .modal-title { font-size: 0.95rem; }
        #journalModal .modal-title i { font-size: 0.85rem; }

        #journalModal label {
            font-size: 0.72rem !important;
            text-transform: uppercase;
            letter-spacing: .03em;
            color: #64748b;
            margin-bottom: 4px !important;
        }

        #journalModal .form-control,
        #journalModal select.form-control,
        #journalModal textarea.form-control {
            font-size: 0.8rem;
            padding: 0.35rem 0.6rem;
            height: calc(1.6em + 0.7rem + 2px);
            border-radius: 6px;
            border-color: #dde1e8;
        }
        #journalModal textarea.form-control { height: auto; }
        #journalModal .form-control:focus {
            border-color: #4f7cff;
            box-shadow: 0 0 0 3px rgba(79,124,255,.12);
        }

        #journalModal .form-control-sm {
            font-size: 0.78rem;
            padding: 0.3rem 0.5rem;
            height: calc(1.5em + 0.6rem + 2px);
            border-radius: 5px;
        }

        #journalModal .form-group { margin-bottom: 0.9rem; }

        #journalModal .section-label {
            text-transform: uppercase;
            font-weight: 700;
            font-size: 0.78rem;
            letter-spacing: .04em;
            color: #334155;
            border-left: 3px solid #4f7cff;
            padding-left: 8px;
        }
        #journalModal hr { margin: 0.35rem 0 0.9rem; border-color: #eef0f3; }

        #journalModal .nav-tabs { border-bottom: 1px solid #eef0f3; }
        #journalModal .nav-tabs .nav-link {
            font-size: 0.85rem;
            font-weight: 700;
            color: #475569;
            padding: 0.6rem 1rem;
            border: none;
            border-bottom: 2px solid transparent;
        }
        #journalModal .nav-tabs .nav-link i { font-size: 0.82rem; margin-right: 5px; }
        #journalModal .nav-tabs .nav-link.active {
            color: #3355d8;
            border-bottom: 2px solid #3355d8;
            background: transparent;
        }
        #journalModal .nav-tabs .nav-link:hover:not(.active) {
            color: #334155;
        }

        #journalModal .table { font-size: 0.78rem; }
        #journalModal .table thead th {
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            font-weight: 700;
            color: #8a93a3;
            border-top: none;
            padding: 0.45rem 0.6rem;
        }
        #journalModal .table td { padding: 0.35rem 0.5rem; vertical-align: middle; }

        #journalModal .btn-sm {
            font-size: 0.75rem;
            padding: 0.3rem 0.7rem;
            border-radius: 6px;
        }
        #journalModal .modal-footer .btn { font-size: 0.78rem; padding: 0.4rem 1.1rem; }
        #journalModal .check-search-wrap { border-radius: 8px !important; }
        #journalModal #checkSearchStatus { font-size: 0.7rem; }

        .journal-entries-table .particulars-column { min-width: 230px; }
        .journal-particulars {
            min-width: 210px;
            color: #334155;
            font-size: 0.88rem;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }

        #transactionTypeSelect { font-weight: 600; }

        .account-picker { position: relative; }

        .account-picker-toggle {
            background-color: #fff;
            border: 1px solid #d5d9e0;
            border-radius: 6px;
            padding: 5px 9px;
            font-size: 0.78rem;
            color: #334155;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .account-picker-toggle:hover {
            border-color: #b9bfca;
        }
        .account-picker.open .account-picker-toggle,
        .account-picker-toggle:focus {
            border-color: #4f7cff;
            box-shadow: 0 0 0 3px rgba(79,124,255,.15);
            outline: none;
        }
        .account-picker-toggle .fa-chevron-right {
            color: #94a3b8;
            transition: transform .15s ease;
            font-size: 0.7rem;
        }
        .account-picker.open .fa-chevron-right { transform: rotate(90deg); }

        .account-picker-label.placeholder { color: #94a3b8; font-weight: 400; }
        .account-picker-label { font-weight: 500; }

        .account-picker-menu {
            display: none;
            position: absolute;
            z-index: 1060;
            top: calc(100% + 6px);
            left: 0;
            width: 480px;
            max-width: 90vw;
            background: #fff;
            border: 1px solid #e2e5eb;
            border-radius: 10px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, .12);
            overflow: hidden;
        }
        .account-picker-menu.account-picker-menu-open { display: block; }

        .account-picker-search-wrap {
            padding: 8px 10px;
            border-bottom: 1px solid #eef0f3;
            background: #fafbfc;
        }
        .account-picker-search-wrap .input-group-text {
            background: #fff;
            border-right: none;
            color: #94a3b8;
        }
        .account-picker-search {
            font-size: 0.76rem;
        }
        .account-picker-search:focus {
            box-shadow: none;
            border-color: #ced4da;
        }

        .account-tree-wrap {
            max-height: min(42vh, 360px);
            overflow-y: auto;
            padding: 4px 0;
        }

        .account-item-row {
            padding: 6px 12px;
            cursor: pointer;
            border-radius: 6px;
            margin: 1px 6px;
        }
        .account-item-row:hover { background-color: #f1f4ff; }
        .account-item-row.selected {
            background-color: #eaf0ff;
        }
        .account-item-row.selected .account-option-label { color: #3355d8; font-weight: 600; }

        .account-option-code {
            font-size: 0.7rem;
            color: #94a3b8;
            display: block;
            line-height: 1.1;
        }
        .account-option-label {
            font-size: 0.85rem;
            color: #334155;
            line-height: 1.25;
            display: block;
        }

        .toggle-folder {
            width: 1.4em;
            text-align: center;
            color: #c9a227 !important;
            cursor: pointer;
            font-size: 0.85em !important;
        }
        .toggle-folder:hover { color: #a4801a !important; }
        .account-tree-leaf-spacer {
            display: inline-block;
            width: 1.4em;
            text-align: center;
            color: #cbd5e1;
            font-size: 0.7em;
        }

        .account-picker-empty {
            padding: 18px 12px;
            text-align: center;
            font-size: 0.8rem;
            color: #94a3b8;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("book-keeping"); ?>
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">

                <?php render_flash_messages(); ?>

                <!-- Add New Journal Entry Modal -->
                <div class="modal fade" id="journalModal" tabindex="-1" role="dialog" aria-labelledby="journalModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
                        <div class="modal-content shadow-lg border-0" style="border-radius:10px; overflow:hidden;">
                            <form method="POST" action="" id="journalForm">
                                <div class="modal-header text-dark" style="background-color:#f8f6d8; border-bottom:2px solid #e8e2a8;">
                                    <h5 class="modal-title mb-0 font-weight-bold" id="journalModalLabel">
                                        <i class="fas fa-plus-circle mr-2 text-primary"></i> Add Journal Entry
                                    </h5>
                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>

                                <!-- Transaction Type -->
                                <div class="px-4 pt-3 pb-1">
                                    <div class="form-group mb-0" style="max-width:280px;">
                                        <label class="mb-1">Transaction Type</label>
                                        <select class="form-control" name="transaction_type" id="transactionTypeSelect" required>
                                            <option value="" selected disabled>---Select Transaction Type---</option>
                                            <option value="Cash Transaction">Cash Transaction</option>
                                            <option value="Non Cash">Non Cash</option>
                                            <option value="Adjustment and Closing Entries">Adjustment and Closing Entries</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Tabs -->
                                <ul class="nav nav-tabs px-4 pt-2" id="journalModalTabs" role="tablist" style="background-color:#fff;">
                                    <li class="nav-item">
                                        <a class="nav-link active" id="entry-tab" data-toggle="tab" href="#entryTabPane" role="tab" aria-controls="entryTabPane" aria-selected="true">
                                            <i class="fas fa-list-alt"></i> Particulars
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" id="docs-tab" data-toggle="tab" href="#docsTabPane" role="tab" aria-controls="docsTabPane" aria-selected="false">
                                            <i class="fas fa-paperclip mr-1"></i> Supporting Documents
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" id="docs-tab" data-toggle="tab" href="#journalTabPane" role="tab" aria-controls="journalTabPane" aria-selected="false">
                                            <i class="fas fa-book"></i></i> Journal Entry
                                        </a>
                                    </li>                                    
                                </ul>

                                <div class="modal-body px-4 py-4" style="max-height:75vh; overflow-y:auto;">
                                    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'] ?? '') ?>">

                                    <div class="tab-content" id="journalModalTabsContent">

                                        <!-- TAB 1: Journal Entry (existing content) -->
                                        <div class="tab-pane fade show active" id="entryTabPane" role="tabpanel" aria-labelledby="entry-tab">

                                            <div class="mb-2">
                                                <span class="section-label">
                                                    <i class="fas fa-search mr-1"></i> Check Reference
                                                </span>
                                                <hr class="mt-1 mb-3">
                                            </div>

                                            <!-- Search Check Number -->
                                            <div class="form-group mb-4">
                                                <label class="font-weight-bold small text-dark mb-1">Search Check Number</label>
                                                <div class="check-search-wrap p-2" style="max-width:320px; background-color:#f8f9fa; border:1px solid #e2e2e2; border-radius:8px;">
                                                    <div class="input-group input-group-sm shadow-sm" style="border-radius:6px; overflow:hidden;">
                                                        <input type="text" class="form-control" id="checkNumberInput" placeholder="e.g. 1915123" style="border-right:none;">
                                                        <div class="input-group-append">
                                                            <button type="button" class="btn btn-primary" id="btnSearchCheck" style="border-top-left-radius:0; border-bottom-left-radius:0;">
                                                                <i class="fas fa-search mr-1"></i> Search
                                                            </button>
                                                        </div>
                                                    </div>
                                                <input type="hidden" name="source_advice_id" id="sourceAdviceId">
                                                <input type="hidden" name="source_check_no" id="sourceCheckNo">
                                                    <small class="text-muted d-block mt-1" id="checkSearchStatus"></small>
                                                </div>
                                            </div>

                                            <div class="mb-2">
                                                <span class="section-label">
                                                    <i class="fas fa-info-circle mr-1"></i> Entry Details
                                                </span>
                                                <hr class="mt-1 mb-3">
                                            </div>

                                            <div class="row">
                                                <!-- Entry Date -->
                                                <div class="col-md-4">
                                                    <div class="form-group mb-3">
                                                        <label class="font-weight-bold small text-dark mb-1">Date</label>
                                                        <input type="date" class="form-control" name="entry_date" value="<?= date('Y-m-d') ?>" required>
                                                    </div>
                                                </div>
                                                <!-- Reference No -->
                                                <div class="col-md-4">
                                                    <div class="form-group mb-3">
                                                        <label class="font-weight-bold small text-dark mb-1">Reference No.</label>
                                                        <input type="text" class="form-control" name="reference_no" value="<?= htmlspecialchars($referencePreview, ENT_QUOTES, 'UTF-8') ?>" readonly aria-readonly="true">
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="form-group mb-3">
                                                        <label class="font-weight-bold small text-dark mb-1">Fund</label>
                                                        <input type="text" class="form-control" name="fund" id="fundSelect" placeholder="Fund" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Description -->
                                            <div class="form-group mb-4">
                                                <label class="font-weight-bold small text-dark mb-1">Particulars</label>
                                                <textarea class="form-control" name="description" id="descriptionInput"  rows="3"></textarea>
                                            </div>        

                                        </div>
                                        <!-- /TAB 1 -->

                                        <!-- TAB 2: Supporting Documents -->
                                        <div class="tab-pane fade" id="docsTabPane" role="tabpanel" aria-labelledby="docs-tab">

                                            <div class="mb-2">
                                                <span class="section-label">
                                                    <i class="fas fa-paperclip mr-1"></i> Supporting Documents
                                                </span>
                                                <hr class="mt-1 mb-3">
                                            </div>

                                            <div class="table-responsive">
                                                <table class="table table-bordered table-sm mb-1" id="docsTable">
                                                    <thead style="background-color:#f3f0df; color:#334155;">
                                                        <tr>
                                                            <th style="width:180px;">Document Date</th>
                                                            <th style="min-width:200px;">Document Type</th>
                                                            <th style="min-width:200px;">Document No.</th>
                                                            <th style="width:40px;"></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="docsBody">
                                                        <!-- one starter row -->
                                                        <tr class="doc-row">
                                                            <td><input type="date" class="form-control form-control-sm" name="doc_date[]"></td>
                                                            <td><input type="text" class="form-control form-control-sm" name="doc_type[]" placeholder="e.g. Official Receipt, Invoice"></td>
                                                            <td><input type="text" class="form-control form-control-sm" name="doc_number[]" placeholder="e.g. OR-000123"></td>
                                                            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeDoc"><i class="fas fa-times"></i></button></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="mt-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="addDoc">
                                                    <i class="fas fa-plus mr-1"></i> Add Document
                                                </button>
                                            </div>

                                        </div>
                                        <!-- /TAB 3 -->
                                        <div class="tab-pane fade" id="journalTabPane" role="tabpanel" aria-labelledby="docs-tab">
                                            <div class="table-responsive">
                                                <table class="table table-bordered table-sm mb-1" id="linesTable">
                                                    <thead style="background-color:#f3f0df; color:#334155;">
                                                        <tr>
                                                            <th style="min-width:220px;">Account</th>
                                                            <th style="min-width:150px;">Memo</th>
                                                            <th style="width:120px;">Debit</th>
                                                            <th style="width:120px;">Credit</th>
                                                            <th style="width:40px;"></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="linesBody">
                                                        <!-- two starter rows: one debit, one credit -->
                                                        <tr class="line-row">
                                                            <td>
                                                                <div class="account-picker dropdown">
                                                                    <input type="hidden" name="line_account[]" class="account-picker-value" required>
                                                                    <button type="button" class="btn btn-sm account-picker-toggle w-100 d-flex justify-content-between align-items-center">
                                                                        <span class="account-picker-label placeholder text-truncate">Select account</span>
                                                                        <i class="fas fa-chevron-right ml-2"></i>
                                                                    </button>
                                                                    <div class="account-picker-menu">
                                                                        <div class="account-picker-search-wrap">
                                                                            <input type="text" class="form-control form-control-sm account-picker-search" placeholder="Search account...">
                                                                        </div>
                                                                        <div class="account-tree-wrap">
                                                                            <ul class="account-tree list-unstyled mb-0">
                                                                                <?php render_account_tree_items($accountsByParent); ?>
                                                                            </ul>
                                                                            <div class="account-picker-empty d-none">No matching account.</div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td><input type="text" class="form-control form-control-sm" name="line_memo[]"></td>
                                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm line-debit" name="line_debit[]"></td>
                                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm line-credit" name="line_credit[]"></td>
                                                            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeLine"><i class="fas fa-times"></i></button></td>
                                                        </tr>
                                                        <tr class="line-row">
                                                            <td>
                                                                <div class="account-picker dropdown">
                                                                    <input type="hidden" name="line_account[]" class="account-picker-value" required>
                                                                    <button type="button" class="btn btn-sm account-picker-toggle w-100 d-flex justify-content-between align-items-center">
                                                                        <span class="account-picker-label placeholder text-truncate">Select account</span>
                                                                        <i class="fas fa-chevron-right ml-2"></i>
                                                                    </button>
                                                                    <div class="account-picker-menu">
                                                                        <div class="account-picker-search-wrap">
                                                                            <input type="text" class="form-control form-control-sm account-picker-search" placeholder="Search account...">
                                                                        </div>
                                                                        <div class="account-tree-wrap">
                                                                            <ul class="account-tree list-unstyled mb-0">
                                                                                <?php render_account_tree_items($accountsByParent); ?>
                                                                            </ul>
                                                                            <div class="account-picker-empty d-none">No matching account.</div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td><input type="text" class="form-control form-control-sm" name="line_memo[]"></td>
                                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm line-debit" name="line_debit[]"></td>
                                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm line-credit" name="line_credit[]"></td>
                                                            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeLine"><i class="fas fa-times"></i></button></td>
                                                        </tr>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr style="background-color:#fafafa;">
                                                            <td colspan="2" class="text-right fw-bold">Totals</td>
                                                            <td class="fw-bold" id="totalDebit">0.00</td>
                                                            <td class="fw-bold" id="totalCredit">0.00</td>
                                                            <td></td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>     
                                            <div class="mb-2">
                                                <span class="section-label">
                                                    <i class="fas fa-list mr-1"></i> Journal Lines
                                                </span>
                                                <hr class="mt-1 mb-3">
                                            </div>

                                            <!-- Journal Lines -->
                                            

                                            <div class="d-flex justify-content-between align-items-center mt-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="addLine">
                                                    <i class="fas fa-plus mr-1"></i> Add Line
                                                </button>
                                                <span class="small font-weight-bold" id="balanceHint"></span>
                                            </div>                                    
                                        </div>  
                                    </div>
                                    <!-- /tab-content -->
                                </div>
                                <!-- /modal-body -->
                                <!-- BUTTONS (shared by both tabs) -->
                                <div class="modal-footer" style="background-color:#f8f9fa;">
                                    <button type="button" class="btn btn-outline-secondary btn-sm px-4" data-dismiss="modal">
                                        <i class="fas fa-times mr-1"></i>
                                        Close
                                    </button>
                                    <button type="reset" class="btn btn-outline-secondary btn-sm px-4">
                                        <i class="fas fa-redo mr-1"></i>
                                        Reset
                                    </button>
                                    <button type="submit" class="btn btn-primary btn-sm px-4 font-weight-bold" name="btnsave">
                                        <i class="fas fa-save mr-1"></i>
                                        Save
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- /Add New Journal Entry Modal -->

                <!-- All Journal Entries Card -->
                <div class="row mt-0">
                    <div class="col-12">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-table mr-2"></i>
                                    All Journal Entries
                                </h6>
                                <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm font-weight-bold ml-auto" data-toggle="modal" data-target="#journalModal">
                                    <i class="fas fa-plus-circle mr-1"></i> JEV Preparation
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="journalTable" class="table table-bordered table-hover table-sm mb-0 align-middle journal-entries-table">
                                        <colgroup>
                                            <col style="width:10%">
                                            <col style="width:11%">
                                            <col style="width:15%">
                                            <col style="width:24%">
                                            <col style="width:19%">
                                            <col style="width:7%">
                                            <col style="width:7%">
                                            <col style="width:7%">
                                        </colgroup>
                                        <thead class="align-middle text-start" style="background-color:#f3f0df; color:#334155;">
                                            <tr>
                                                <th class="fw-bold">Date</th>
                                                <th class="fw-bold">Fund</th>
                                                <th class="fw-bold">Reference No.</th>
                                                <th class="fw-bold particulars-column">Particulars</th>
                                                <th class="fw-bold">Account</th>
                                                <th class="fw-bold text-right">Debit</th>
                                                <th class="fw-bold text-right">Credit</th>
                                                <th class="fw-bold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php if (empty($entries)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center text-muted">No journal entries found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($entries as $e): ?>
                                                <?php $lineCount = max(count($e['lines']), 1); ?>
                                                <?php foreach ($e['lines'] as $idx => $line): ?>
                                                <tr>
                                                    <?php if ($idx === 0): ?>
                                                        <?php $description = trim((string) ($e['description'] ?? '')); ?>
                                                        <td rowspan="<?= $lineCount ?>"><?= htmlspecialchars($e['entry_date']) ?></td>
                                                        <td rowspan="<?= $lineCount ?>"><?= htmlspecialchars($e['fund']) ?></td>
                                                        <td rowspan="<?= $lineCount ?>"><?= htmlspecialchars($e['reference_no']) ?></td>
                                                        <td class="particulars-column" rowspan="<?= $lineCount ?>">
                                                            <div class="journal-particulars"><?= htmlspecialchars($description !== '' ? $description : 'No particulars provided') ?></div>
                                                        </td>
                                                    <?php endif; ?>
                                                    <td><?= htmlspecialchars($line['account_code'] . ' - ' . $line['account_name']) ?></td>
                                                    <td class="text-right"><?= $line['debit']  > 0 ? number_format($line['debit'], 2)  : '' ?></td>
                                                    <td class="text-right"><?= $line['credit'] > 0 ? number_format($line['credit'], 2) : '' ?></td>
                                                    <?php if ($idx === 0): ?>
                                                        <td rowspan="<?= $lineCount ?>">
                                                            <?php if (in_array($e['status'], ['Posted', 'For Review'], true)): ?>
                                                                <span class="badge bg-warning text-dark">For Review</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-secondary">Void</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endif; ?>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /All Journal Entries Card -->
            </div>
        </section>
        <!-- /.content -->
    </div><!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<?php js(); ?>

<!-- Enable search/sort/pagination on the already-rendered table -->
<!-- Requires jQuery + DataTables JS/CSS to be included via js()/head(); -->
<!-- If DataTables is not part of your project, you can safely remove this script block -->
<script>
$(function () {
    if ($.fn.DataTable) {
        $('#journalTable').DataTable({
            paging: true,
            searching: true,
            ordering: true,
            info: true
        });
    }

    // ---- Dynamic journal lines (add/remove/totals) ----
    const $linesBody = $('#linesBody');

    function recalcTotals() {
        let totalDebit = 0, totalCredit = 0;
        $('.line-debit').each(function () { totalDebit  += parseFloat($(this).val()) || 0; });
        $('.line-credit').each(function () { totalCredit += parseFloat($(this).val()) || 0; });
        $('#totalDebit').text(totalDebit.toFixed(2));
        $('#totalCredit').text(totalCredit.toFixed(2));

        const $hint = $('#balanceHint');
        if (totalDebit === totalCredit && totalDebit > 0) {
            $hint.text('Balanced ✓').removeClass('text-danger').addClass('text-success');
        } else {
            $hint.text('Debit and Credit totals must match before saving.').removeClass('text-success').addClass('text-danger');
        }
    }

    $('#addLine').on('click', function () {
        const $first = $linesBody.find('tr.line-row').first().clone();
        $first.find('input[type="text"], input[type="number"]').val('');
        // Reset the cloned account picker back to its unselected state
        $first.find('.account-picker-value').val('');
        $first.find('.account-picker-label').text('Select account').addClass('placeholder');
        $first.find('.account-picker').removeClass('open');
        $first.find('.account-picker-search').val('');
        $first.find('.account-item-row.selected').removeClass('selected');
        // Collapse any sub-accounts that may have been left open, and reset folder icons
        $first.find('.account-subitem').addClass('d-none');
        $first.find('.toggle-folder').removeClass('fa-caret-down').addClass('fa-caret-right');
        $first.find('.account-item').removeClass('d-none search-hidden');
        $first.find('.account-picker-empty').addClass('d-none');
        $linesBody.append($first);
    });

    // ---- Custom collapsible Account picker (used in each journal line) ----

    let $activeAccountPicker = $();

    function closeAccountPicker() {
        if (!$activeAccountPicker.length) return;
        const $menu = $activeAccountPicker.data('accountMenu');
        if ($menu && $menu.length) {
            $menu.removeClass('account-picker-menu-open').appendTo($activeAccountPicker).css({
                position: '', width: '', maxWidth: '', maxHeight: '', left: '', top: ''
            });
            $menu.find('.account-tree-wrap').css('max-height', '');
        }
        $activeAccountPicker.removeClass('open');
        $activeAccountPicker = $();
    }

    function showAccountTree($picker) {
        const $menu = $picker.data('accountMenu') || $picker;
        $menu.find('.account-tree li.account-item').removeClass('d-none search-hidden');
        $menu.find('.account-tree .toggle-folder').removeClass('fa-caret-right').addClass('fa-caret-down');
    }

    // Open/close a picker when its toggle button is clicked
    $(document).on('click', '.account-picker-toggle', function (e) {
        e.stopPropagation();
        const $picker = $(this).closest('.account-picker');
        const wasOpen = $picker.hasClass('open');
        closeAccountPicker();
        if (!wasOpen) {
            $picker.addClass('open');
            showAccountTree($picker);
            const buttonRect = this.getBoundingClientRect();
            const viewportWidth = window.innerWidth;
            const viewportHeight = window.innerHeight;
            const menuWidth = Math.min(480, viewportWidth - 24);
            const $menu = $picker.find('.account-picker-menu');
            $picker.data('accountMenu', $menu);
            $activeAccountPicker = $picker;
            $menu.appendTo(document.body).addClass('account-picker-menu-open');
            const menuTop = buttonRect.bottom + 6;
            const availableBelow = Math.max(120, viewportHeight - menuTop - 12);
            const maxMenuHeight = Math.min(460, availableBelow);
            $menu.css({
                position: 'fixed',
                width: menuWidth + 'px',
                maxWidth: 'none',
                maxHeight: maxMenuHeight + 'px',
                left: Math.max(12, Math.min(buttonRect.left, viewportWidth - menuWidth - 12)) + 'px',
                top: menuTop + 'px'
            });
            const searchHeight = $menu.find('.account-picker-search-wrap').outerHeight() || 48;
            $menu.find('.account-tree-wrap').css('max-height', Math.max(72, maxMenuHeight - searchHeight - 8) + 'px');
            $menu.find('.account-picker-search').val('').trigger('focus');
        }
    });

    // Expand/collapse sub-accounts when a folder caret is clicked (does not select the account)
    $(document).on('click', '.toggle-folder', function (e) {
        e.stopPropagation();
        const $icon         = $(this);
        const $tree          = $icon.closest('.account-tree');
        const parentCode     = $icon.data('target');
        const $directChildren = $tree.find('li.account-item[data-parent="' + parentCode + '"]');
        const isOpening      = $icon.hasClass('fa-caret-right');

        if (isOpening) {
            $directChildren.removeClass('d-none');
            $icon.removeClass('fa-caret-right').addClass('fa-caret-down');
        } else {
            let toHide  = $directChildren;
            let frontier = $directChildren;
            while (frontier.length) {
                let next = $();
                frontier.each(function () {
                    const code = $(this).data('code');
                    next = next.add($tree.find('li.account-item[data-parent="' + code + '"]'));
                });
                toHide  = toHide.add(next);
                frontier = next;
            }
            toHide.addClass('d-none');
            toHide.find('.toggle-folder.fa-caret-down').removeClass('fa-caret-down').addClass('fa-caret-right');
            $icon.removeClass('fa-caret-down').addClass('fa-caret-right');
        }
    });

    // Pick an account (works for parent or leaf accounts)
    $(document).on('click', '.account-option-label-wrap', function (e) {
        e.stopPropagation();
        const $picker = $activeAccountPicker;
        if (!$picker.length) return;
        const $menu = $picker.data('accountMenu');
        $menu.find('.account-item-row.selected').removeClass('selected');
        $(this).closest('.account-item-row').addClass('selected');
        $picker.find('.account-picker-value').val($(this).data('code'));
        $picker.find('.account-picker-label')
            .text($(this).data('label'))
            .removeClass('placeholder')
            .attr('title', $(this).data('label'));
        closeAccountPicker();
    });

    // Live search: filter accounts by code/name, auto-expanding matches so
    // results aren't hidden behind a collapsed parent while searching.
    $(document).on('input', '.account-picker-search', function () {
        const $picker = $activeAccountPicker;
        if (!$picker.length) return;
        const $menu = $picker.data('accountMenu');
        const $tree   = $menu.find('.account-tree');
        const term    = $(this).val().trim().toLowerCase();
        const $items  = $tree.find('li.account-item');

        if (term === '') {
            $items.removeClass('search-hidden');
            showAccountTree($picker);
            $menu.find('.account-picker-empty').addClass('d-none');
            return;
        }

        $items.removeClass('d-none').addClass('search-hidden');
        let anyMatch = false;

        $items.each(function () {
            const $li = $(this);
            if (($li.data('search') || '').toString().includes(term)) {
                anyMatch = true;
                $li.removeClass('search-hidden');
                // Also reveal every ancestor so the match is visible in context
                let code = $li.data('parent');
                while (code) {
                    const $ancestor = $tree.find('li.account-item[data-code="' + code + '"]');
                    $ancestor.removeClass('search-hidden');
                    $ancestor.find('> .account-item-row .toggle-folder').removeClass('fa-caret-right').addClass('fa-caret-down');
                    code = $ancestor.data('parent');
                }
            }
        });

        $items.filter('.search-hidden').addClass('d-none');
        $menu.find('.account-picker-empty').toggleClass('d-none', anyMatch);
    });

    // Keep the menu open when clicking inside it (search box, empty areas, scrollbar)
    $(document).on('click', '.account-picker-menu', function (e) {
        e.stopPropagation();
    });

    // Close any open picker when clicking elsewhere
    $(document).on('click', function (e) {
        if ($(e.target).closest('.account-picker-menu.account-picker-menu-open').length) return;
        closeAccountPicker();
    });

    $('#journalModal .modal-body').on('scroll', function () {
        closeAccountPicker();
    });
    $(window).on('resize', function () {
        closeAccountPicker();
    });

    $linesBody.on('click', '.removeLine', function () {
        if ($linesBody.find('tr.line-row').length > 2) {
            $(this).closest('tr').remove();
            recalcTotals();
        }
    });

    $linesBody.on('input', '.line-debit, .line-credit', recalcTotals);
    recalcTotals();

    // ---- Dynamic supporting-document rows (add/remove) ----
    const $docsBody = $('#docsBody');

    $('#addDoc').on('click', function () {
        const $first = $docsBody.find('tr.doc-row').first().clone();
        $first.find('input').val('');
        $docsBody.append($first);
    });

    $docsBody.on('click', '.removeDoc', function () {
        if ($docsBody.find('tr.doc-row').length > 1) {
            $(this).closest('tr').remove();
        }
    });

    // ---- Approved bank advice lookup ----
    let loadedParticulars = '';
    $('#btnSearchCheck').on('click', function () {
        const checkNo = $('#checkNumberInput').val().trim();
        const $status = $('#checkSearchStatus');

        if (checkNo === '') {
            $status.text('Please enter a check number to search.').removeClass('text-success').addClass('text-danger');
            return;
        }

        const currentParticulars = $('#descriptionInput').val();
        if (currentParticulars !== loadedParticulars && currentParticulars !== '' &&
            !window.confirm('Searching again will replace your edited Particulars text. Continue?')) {
            return;
        }
        $status.empty().removeClass('text-danger text-success text-muted');
        $.getJSON(window.location.pathname, { action: 'lookup_bank_advice', check_no: checkNo })
            .done(function (result) {
                if (result.status !== 'found') {
                    $status.text(result.message || 'Unable to find an approved bank advice.')
                        .removeClass('text-success text-muted').addClass('text-danger');
                    return;
                }
                $('#descriptionInput').val(result.particulars);
                loadedParticulars = result.particulars;
                $('#sourceAdviceId').val(result.advice_id);
                $('#sourceCheckNo').val(result.check_no);
                if (result.fund) {
                    $('#fundSelect').val(result.fund);
                }
                $status.empty().removeClass('text-danger text-muted text-success');
            })
            .fail(function () {
                $status.text('Unable to search bank advice right now.')
                    .removeClass('text-success text-muted').addClass('text-danger');
            });
    });

    <?php if ($reopen_modal): ?>
    // Re-open the Add Journal Entry modal automatically if the last save attempt failed,
    // so the user doesn't lose context after the redirect. Default back to the first tab.
    $('#journalModal').modal('show');
    $('#entry-tab').tab('show');
    <?php endif; ?>
});
</script>
</body>
</html>
