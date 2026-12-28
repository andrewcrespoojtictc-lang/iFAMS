<?php
include "./system.php";
require_once __DIR__ . "/BANKADVICE/apps/cac/db.php";

$current_page = "profile-photo";
$current_section = "profile";
$userId = (int) ($_SESSION['user_id'] ?? 0);
$defaultPhoto = ROOT . "assets/img/avatar5.png";
$uploadDirectory = __DIR__ . "/assets/img/profile-photos";
if (empty($_SESSION['profile_photo_csrf'])) {
    $_SESSION['profile_photo_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $respond = static function (int $status, array $payload): void {
        http_response_code($status);
        echo json_encode($payload);
        exit;
    };

    if (!hash_equals($_SESSION['profile_photo_csrf'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
        $respond(403, ['success' => false, 'message' => 'Your session has expired. Reload the page and try again.']);
    }
    if (empty($_FILES['profile_photo']) || $_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
        $respond(400, ['success' => false, 'message' => 'Choose an image to upload.']);
    }

    $upload = $_FILES['profile_photo'];
    if ($upload['size'] > 5 * 1024 * 1024) {
        $respond(400, ['success' => false, 'message' => 'The image must be 5 MB or smaller.']);
    }

    $imageInfo = @getimagesize($upload['tmp_name']);
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$imageInfo || !isset($allowedTypes[$mimeType]) || $imageInfo[0] > 6000 || $imageInfo[1] > 6000) {
        $respond(400, ['success' => false, 'message' => 'Use a JPEG, PNG, or WebP image up to 6000 by 6000 pixels.']);
    }

    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        $respond(500, ['success' => false, 'message' => 'The photo upload folder is unavailable.']);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    $targetPath = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
        $respond(500, ['success' => false, 'message' => 'The photo could not be saved.']);
    }

    try {
        $oldPhotoStmt = $conn->prepare('SELECT photo_path FROM public.user_profile_photos WHERE user_id = ?');
        $oldPhotoStmt->execute([$userId]);
        $oldPhoto = $oldPhotoStmt->fetchColumn();

        $saveStmt = $conn->prepare(
            'INSERT INTO public.user_profile_photos (user_id, photo_path) VALUES (?, ?) ' .
            'ON CONFLICT (user_id) DO UPDATE SET photo_path = EXCLUDED.photo_path, updated_at = CURRENT_TIMESTAMP'
        );
        $relativePath = 'assets/img/profile-photos/' . $filename;
        $saveStmt->execute([$userId, $relativePath]);

        if ($oldPhoto && strpos($oldPhoto, 'assets/img/profile-photos/') === 0) {
            $oldFilename = basename($oldPhoto);
            if ($oldFilename !== $filename) {
                $oldPath = $uploadDirectory . DIRECTORY_SEPARATOR . $oldFilename;
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
        }

        $respond(200, ['success' => true, 'photo_url' => ROOT . $relativePath . '?v=' . time(), 'message' => 'Profile photo updated.']);
    } catch (Throwable $e) {
        @unlink($targetPath);
        error_log($e->getMessage());
        $respond(500, ['success' => false, 'message' => 'The photo could not be saved to your profile.']);
    }
}

$profileStmt = $conn->prepare(
    'SELECT u.first_name, u.middle_name, u.last_name, u.user_role, p.photo_path ' .
    'FROM public."user" u LEFT JOIN public.user_profile_photos p ON p.user_id = u.user_id ' .
    'WHERE u.user_id = ? LIMIT 1'
);
$profileStmt->execute([$userId]);
$profile = $profileStmt->fetch();
if (!$profile) {
    http_response_code(404);
    $profile = ['first_name' => '', 'middle_name' => '', 'last_name' => '', 'user_role' => $_SESSION['user_role'] ?? '', 'photo_path' => null];
}
$fullName = trim(implode(' ', array_filter([
    trim($profile['first_name'] ?? ''),
    trim($profile['middle_name'] ?? ''),
    trim($profile['last_name'] ?? ''),
], static function ($part) { return $part !== ''; })));
$photoUrl = !empty($profile['photo_path']) ? ROOT . ltrim($profile['photo_path'], '/') : $defaultPhoto;
$role = ucfirst(strtolower((string) ($profile['user_role'] ?? '')));

function profile_photo_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My.ILIGAN | Profile Photo</title>
  <?php head(); ?>
  <style>
    #background { 
      background: #e9e9e9; 
      min-height: calc(100vh - 57px); 
    }
    #background .content-header h1 {
       color: #343a40; 
       font-size: 24px; 
       font-weight: 400; 
       text-shadow: none; 
    }
    .profile-photo-card { 
      max-width: 600px;
      margin: 12px 0; 
      border: 1px solid #d5dce5; 
      border-radius: 6px; 
      box-shadow: 0 1px 4px rgba(0,0,0,.12);
    }
    .profile-photo-card > .card-body {
      padding: 24px;
      border: 1px solid #BBBBBB;
      border-radius: 5px;
      padding: 15px 15px 35px 15px !important;
    }
    .photo-crop-shell {
      max-width: 532px;
      width: 100%;
      text-align: left;
    }
    .crop-stage {
      position: relative;
      width: 500px;
      height: 265px;
      margin: 0 0 12px;
      overflow: hidden;
      border: 1px solid #d5dce5;
      border-radius: 0;
      background-color: #919294;
      background-image:
        linear-gradient(45deg, #6f7174 25%, transparent 25%),
        linear-gradient(-45deg, #6f7174 25%, transparent 25%),
        linear-gradient(45deg, transparent 75%, #6f7174 75%),
        linear-gradient(-45deg, transparent 75%, #6f7174 75%);
      background-size: 16px 16px;
      background-position: 0 0, 0 8px, 8px -8px, -8px 0;
      touch-action: none;
    }
    #photo-crop-canvas {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      cursor: grab;
    }
    #photo-crop-canvas.dragging { cursor: grabbing; }
    .crop-actions {
      display: flex;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: start;
      gap: 8px;
    }
    .crop-actions .btn-group {
      display: flex;
    }
    .crop-actions .btn {
      border-radius: 0;
      min-height: 44px;
      padding: 8px 16px;
      font-size: 20px;
    }
    .crop-actions .btn i,
    .crop-actions .btn .fas,
    .crop-actions .btn .fa {
      font-size: 20px;
    }
    .crop-actions .btn:first-child { border-radius: 4px 0 0 4px; }
    .crop-actions .btn:last-child { border-radius: 0 4px 4px 0; }
    #profile-photo-input {
      position: absolute;
      width: 1px;
      height: 1px;
      opacity: 0;
      pointer-events: none;
    }
    .crop-action-icons { gap: 0; }
    .crop-action-icons .btn { width: 52px; }
    .crop-action-files .btn { min-width: 135px; }
    .crop-action-files .save-image-btn { min-width: 145px; }
    #profile-photo-success-modal .modal-dialog {
      max-width: 480px;
      margin: 1.75rem auto;
    }
    #profile-photo-success-modal .modal-content {
      border: 0;
      border-radius: 4px;
    }
    #profile-photo-success-modal .modal-body {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 16px;
      color: #17a2b8;
      font-size: 16px;
    }
    #profile-photo-success-modal .modal-body i {
      margin-right: 5px;
      font-size: 20px;
      color: #17A2B8;
    }
    #profile-photo-success-modal .btn {
      min-width: 64px;
      height: 40px;
      font-size: 16px;
      background-color: #17A2B8;
      border-color: #17A2B8;
    }
    @media (max-width: 575px) {
      .profile-photo-card { width: 100%; }
      #profile-photo-success-modal .modal-dialog {
        max-width: calc(100% - 24px);
        margin: 1.75rem auto;
      }
      .crop-stage { height: 250px; }
      .crop-actions { flex-wrap: wrap; }
      .crop-action-icons { width: 100%; }
      .crop-action-icons .btn { flex: 1; }
      .crop-action-files { width: 100%; }
      .crop-action-files .btn { flex: 1; min-width: 0; }
    }
  </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
  <?php navbar(); ?>
  <?php sidebar(); ?>
  <div class="content-wrapper" id="background">
    <section class="content-header">
      <div class="container-fluid"><h1 style="font-size: 28pxq">Profile Photo</h1></div>
    </section>
    <section class="content">
      <div class="container-fluid">
        <div class="card profile-photo-card">
          <div class="card-body text-center">
            <div id="upload-message" class="alert d-none" role="status" aria-live="polite"></div>
            <div class="photo-crop-shell">
              <div class="crop-stage" id="crop-stage">
                <canvas id="photo-crop-canvas" aria-label="Profile photo crop area"></canvas>
              </div>
              <div class="crop-actions">
                <div class="btn-group crop-action-icons" role="group" aria-label="Image controls">
                  <button type="button" class="btn btn-primary" id="rotate-photo" title="Rotate left"><i class="fas fa-undo"></i></button>
                  <button type="button" class="btn btn-primary" id="zoom-in-photo" title="Zoom in"><i class="fas fa-search-plus"></i></button>
                  <button type="button" class="btn btn-primary" id="zoom-out-photo" title="Zoom out"><i class="fas fa-search-minus"></i></button>
                </div>
                <div class="btn-group crop-action-files" role="group" aria-label="Photo actions" style="margin-left: -5px;">
                  <button type="button" class="btn btn-info" id="select-photo"><i class="fas fa-image"></i> Select Photo</button>
                  <button type="button" class="btn btn-danger save-image-btn" id="save-photo"><i class="fas fa-crop"></i> Crop &amp; Save</button>
                </div>
                <input id="profile-photo-input" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Choose a new profile photo">
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>
  <div class="modal fade" id="profile-photo-success-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content">
        <div class="modal-body">
          <span><i class="fas fa-check"></i> Profile Photo successfully updated.</span>
          <button type="button" class="btn btn-info" data-dismiss="modal">OK</button>
        </div>
      </div>
    </div>
  </div>
  <?php footer(); ?>
</div>
<?php js(); ?>
<script>
(function () {
  var input = document.getElementById('profile-photo-input');
  var stage = document.getElementById('crop-stage');
  var canvas = document.getElementById('photo-crop-canvas');
  var ctx = canvas.getContext('2d');
  var message = document.getElementById('upload-message');
  var source = null;
  var objectUrl = null;
  var rotation = 0;
  var zoom = 1;
  var baseScale = 1;
  var rotatedCanvas = null;
  var imageX = 0;
  var imageY = 0;
  var dragging = false;
  var dragStartX = 0;
  var dragStartY = 0;
  var dragImageX = 0;
  var dragImageY = 0;
  var stageWidth = 0;
  var stageHeight = 0;
  var cropSize = 250;

  function currentCropSize() {
    return 250;
  }

  function cropBox() {
    var size = currentCropSize();
    return {
      left: (stageWidth - size) / 2,
      top: (stageHeight - size) / 2,
      size: size
    };
  }

  function resizedSource() {
    if (!source) return null;
    var canvasSource = getRotatedCanvas();
    return { width: canvasSource.width, height: canvasSource.height };
  }

  function getRotatedCanvas() {
    if (!source) return null;
    if (!rotatedCanvas) {
      rotatedCanvas = document.createElement('canvas');
      var quarterTurn = Math.abs(rotation % 180) === 90;
      rotatedCanvas.width = quarterTurn ? source.naturalHeight : source.naturalWidth;
      rotatedCanvas.height = quarterTurn ? source.naturalWidth : source.naturalHeight;
      var rotatedContext = rotatedCanvas.getContext('2d');
      if (rotation === 90) {
        rotatedContext.translate(rotatedCanvas.width, 0);
        rotatedContext.rotate(Math.PI / 2);
      } else if (rotation === 180) {
        rotatedContext.translate(rotatedCanvas.width, rotatedCanvas.height);
        rotatedContext.rotate(Math.PI);
      } else if (rotation === 270) {
        rotatedContext.translate(0, rotatedCanvas.height);
        rotatedContext.rotate(-Math.PI / 2);
      }
      rotatedContext.drawImage(source, 0, 0);
    }
    return rotatedCanvas;
  }

  function fitImage(center) {
    var box = cropBox();
    var size = resizedSource();
    if (!size) return;
    baseScale = Math.max(box.size / size.width, box.size / size.height);
    if (center) {
      var drawnWidth = size.width * baseScale * zoom;
      var drawnHeight = size.height * baseScale * zoom;
      imageX = box.left + (box.size - drawnWidth) / 2;
      imageY = box.top + (box.size - drawnHeight) / 2;
    }
  }

  function constrainImage() {
    var box = cropBox();
    var size = resizedSource();
    if (!size) return;
    var drawnWidth = size.width * baseScale * zoom;
    var drawnHeight = size.height * baseScale * zoom;
    var minX = box.left + box.size - drawnWidth;
    var maxX = box.left;
    var minY = box.top + box.size - drawnHeight;
    var maxY = box.top;
    if (minX > maxX) {
      imageX = box.left + (box.size - drawnWidth) / 2;
    } else {
      imageX = Math.min(maxX, Math.max(minX, imageX));
    }
    if (minY > maxY) {
      imageY = box.top + (box.size - drawnHeight) / 2;
    } else {
      imageY = Math.min(maxY, Math.max(minY, imageY));
    }
  }

  function draw() {
    if (!source) return;
    var ratio = window.devicePixelRatio || 1;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, stageWidth, stageHeight);
    var box = cropBox();
    var size = resizedSource();
    var drawnWidth = size.width * baseScale * zoom;
    var drawnHeight = size.height * baseScale * zoom;

    ctx.save();
    ctx.beginPath();
    ctx.rect(box.left, box.top, box.size, box.size);
    ctx.clip();
    ctx.drawImage(getRotatedCanvas(), imageX, imageY, drawnWidth, drawnHeight);
    ctx.restore();

    ctx.save();
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.strokeStyle = '#4d83d5';
    ctx.lineWidth = 1;
    ctx.strokeRect(
      box.left + 0.5,
      box.top + 0.5,
      box.size - 1,
      box.size - 1
    );
    ctx.restore();
  }

  function resizeCanvas() {
    stageWidth = stage.clientWidth;
    stageHeight = stage.clientHeight;
    var ratio = window.devicePixelRatio || 1;
    canvas.width = Math.round(stageWidth * ratio);
    canvas.height = Math.round(stageHeight * ratio);
    cropSize = currentCropSize();
    if (source) {
      fitImage(true);
      constrainImage();
    }
    draw();
  }

  function loadImage(url, shouldRevoke) {
    var img = new Image();
    img.onload = function () {
      source = img;
      rotation = 0;
      zoom = 1;
      rotatedCanvas = null;
      resizeCanvas();
      fitImage(true);
      constrainImage();
      draw();
      if (shouldRevoke && objectUrl) URL.revokeObjectURL(objectUrl);
    };
    img.onerror = function () {
      message.className = 'alert alert-danger';
      message.textContent = 'This image could not be opened.';
    };
    img.src = url;
  }

  function pointerPosition(event) {
    var rect = canvas.getBoundingClientRect();
    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
  }

  canvas.addEventListener('pointerdown', function (event) {
    if (!source) return;
    dragging = true;
    canvas.classList.add('dragging');
    canvas.setPointerCapture(event.pointerId);
    var point = pointerPosition(event);
    dragStartX = point.x;
    dragStartY = point.y;
    dragImageX = imageX;
    dragImageY = imageY;
  });
  canvas.addEventListener('pointermove', function (event) {
    if (!dragging) return;
    var point = pointerPosition(event);
    imageX = dragImageX + point.x - dragStartX;
    imageY = dragImageY + point.y - dragStartY;
    constrainImage();
    draw();
  });
  function stopDragging(event) {
    if (!dragging) return;
    dragging = false;
    canvas.classList.remove('dragging');
    if (event.pointerId && canvas.hasPointerCapture(event.pointerId)) {
      canvas.releasePointerCapture(event.pointerId);
    }
  }
  canvas.addEventListener('pointerup', stopDragging);
  canvas.addEventListener('pointercancel', stopDragging);

  document.getElementById('rotate-photo').addEventListener('click', function () {
    if (!source) return;
    rotation = (rotation - 90 + 360) % 360;
    rotatedCanvas = null;
    fitImage(true);
    constrainImage();
    draw();
  });
  document.getElementById('zoom-in-photo').addEventListener('click', function () {
    if (!source) return;
    zoom = Math.min(3, zoom + 0.1);
    constrainImage();
    draw();
  });
  document.getElementById('zoom-out-photo').addEventListener('click', function () {
    if (!source) return;
    zoom = Math.max(1, zoom - 0.1);
    fitImage(false);
    constrainImage();
    draw();
  });
  document.getElementById('select-photo').addEventListener('click', function () {
    input.click();
  });

  input.addEventListener('change', function () {
    if (!input.files || !input.files.length) return;
    var file = input.files[0];
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
      message.className = 'alert alert-danger';
      message.textContent = 'Use a JPEG, PNG, or WebP image.';
      input.value = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      message.className = 'alert alert-danger';
      message.textContent = 'The image must be 5 MB or smaller.';
      input.value = '';
      return;
    }
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = URL.createObjectURL(file);
    loadImage(objectUrl, true);
  });

  document.getElementById('save-photo').addEventListener('click', function () {
    if (!source) {
      message.className = 'alert alert-danger';
      message.textContent = 'Please select a photo first.';
      return;
    }

    var box = cropBox();
    var exportCanvas = document.createElement('canvas');
    exportCanvas.width = 500;
    exportCanvas.height = 500;
    var exportContext = exportCanvas.getContext('2d');
    var size = resizedSource();
    var drawnWidth = size.width * baseScale * zoom;
    var drawnHeight = size.height * baseScale * zoom;
    var scale = 500 / box.size;
    exportContext.save();
    exportContext.drawImage(
      getRotatedCanvas(),
      (imageX - box.left) * scale,
      (imageY - box.top) * scale,
      drawnWidth * scale,
      drawnHeight * scale
    );
    exportContext.restore();

    exportCanvas.toBlob(function (blob) {
      if (!blob) {
        message.className = 'alert alert-danger';
        message.textContent = 'The cropped photo could not be created.';
        return;
      }
      var formData = new FormData();
      formData.append('profile_photo', blob, 'profile-photo.jpg');
      formData.append('csrf_token', <?= json_encode($_SESSION['profile_photo_csrf']) ?>);
      fetch(window.location.href, { method: 'POST', body: formData, credentials: 'same-origin' })
        .then(function (response) { return response.json().then(function (body) { return { ok: response.ok, body: body }; }); })
        .then(function (result) {
          if (!result.ok || !result.body.success) throw new Error(result.body.message || 'Upload failed.');
          var sidebarImages = document.querySelectorAll('.main-sidebar img.profile-photo');
          for (var i = 0; i < sidebarImages.length; i++) sidebarImages[i].src = result.body.photo_url;
          message.className = 'alert d-none';
          $('#profile-photo-success-modal').modal('show');
        })
        .catch(function (error) {
          message.className = 'alert alert-danger';
          message.textContent = error.message || 'The photo could not be uploaded.';
        })
        .then(function () { input.value = ''; });
    }, 'image/jpeg', 0.92);
  });

  canvas.addEventListener('wheel', function (event) {
    if (!source) return;
    event.preventDefault();
    zoom = Math.max(1, Math.min(3, zoom + (event.deltaY < 0 ? 0.1 : -0.1)));
    constrainImage();
    draw();
  }, { passive: false });

  var initialPhotoUrl = <?= json_encode($photoUrl) ?>;
  if (initialPhotoUrl) loadImage(initialPhotoUrl, false);
  if (window.ResizeObserver) {
    new ResizeObserver(resizeCanvas).observe(stage);
  } else {
    window.addEventListener('resize', resizeCanvas);
  }
  resizeCanvas();
})();
</script>
</body>
</html>
