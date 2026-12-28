<?php
include __DIR__ . '/system.php';

if (has_module_access('book-keeping')) {
  header('Location: ' . ROOT . 'BOOK_KEEPING/apps/book_keeping/accounts.php');
} else {
  header('Location: ' . ROOT . 'home.php?access_denied=book-keeping');
}
exit;
