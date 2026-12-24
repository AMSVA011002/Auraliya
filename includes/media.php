<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

const MAX_IMAGE_BYTES = 4194304;
const MAX_PRODUCT_IMAGES = 20;

function uploadedImageFiles(string $field, bool $multiple = false): array
{
    if (!class_exists('finfo')) {
        throw new RuntimeException('The PHP Fileinfo extension is required for secure image uploads.');
    }
    if (!isset($_FILES[$field])) {
        return [];
    }

    $files = $_FILES[$field];
    if (!is_array($files) || !array_key_exists('error', $files)) {
        throw new RuntimeException('The uploaded image could not be read.');
    }

    $entries = [];
    if ($multiple) {
        foreach (['name', 'tmp_name', 'size', 'error'] as $key) {
            if (!isset($files[$key]) || !is_array($files[$key])) {
                throw new RuntimeException('The uploaded images could not be read.');
            }
        }
        foreach ($files['error'] as $index => $error) {
            $entries[] = [
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $error,
            ];
        }
    } else {
        $entries[] = [
            'tmp_name' => $files['tmp_name'] ?? '',
            'error' => $files['error'],
        ];
    }

    $validated = [];
    foreach ($entries as $entry) {
        $error = filter_var($entry['error'], FILTER_VALIDATE_INT);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('Each image must be smaller than 4 MB.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_string($entry['tmp_name']) || $entry['tmp_name'] === ''
            || !is_uploaded_file($entry['tmp_name'])) {
            throw new RuntimeException('An image could not be uploaded. Please choose the files again.');
        }

        $size = filesize($entry['tmp_name']);
        if (!is_int($size) || $size < 1 || $size >= MAX_IMAGE_BYTES) {
            throw new RuntimeException('Each image must be smaller than 4 MB.');
        }

        $detector = new finfo(FILEINFO_MIME_TYPE);
        $mime = $detector->file($entry['tmp_name']);
        $image = getimagesize($entry['tmp_name']);
        if (!is_string($mime) || !is_array($image) || !isset($image['mime'], $image[0], $image[1])
            || $mime !== $image['mime']) {
            throw new RuntimeException('Only valid JPEG, PNG, or WebP images are accepted.');
        }
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $width = (int) $image[0];
        $height = (int) $image[1];
        if (!isset($extensions[$mime]) || $width < 1 || $height < 1 || $width > 8000 || $height > 8000
            || $width * $height > 20000000) {
            throw new RuntimeException('Use a JPEG, PNG, or WebP image no larger than 8,000 × 8,000 pixels.');
        }

        $validated[] = ['tmp_name' => $entry['tmp_name'], 'extension' => $extensions[$mime]];
    }
    return $validated;
}

function storeUploadedImage(array $image, string $kind): string
{
    do {
        $filename = bin2hex(random_bytes(16)) . '.' . ($image['extension'] ?? '');
        $storedPath = storeUploadedImageAs($image, $kind, $filename);
    } while ($storedPath === null);

    return $storedPath;
}

function storeUploadedProductImage(array $image, string $productSku, string $productName, int $sequence): string
{
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,63}$/', $productSku)
        || $sequence < 1 || !isset($image['extension'])
        || !in_array($image['extension'], ['jpg', 'png', 'webp'], true)) {
        throw new RuntimeException('The image upload was not valid.');
    }

    $name = preg_replace('/[^A-Za-z0-9]+/', '-', trim($productName));
    $name = trim((string) $name, '-');
    if ($name === '') {
        $name = 'product';
    }

    do {
        $filename = 'AureliaLuxe_' . $name . '_' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT)
            . '.' . $image['extension'];
        $storedPath = storeUploadedImageAs($image, 'products', $filename, $productSku);
        $sequence++;
    } while ($storedPath === null);

    return $storedPath;
}

function storeUploadedImageAs(array $image, string $kind, string $filename, ?string $subdirectory = null): ?string
{
    if (!in_array($kind, ['products', 'profiles'], true)
        || !isset($image['tmp_name'], $image['extension'])
        || !is_string($image['tmp_name']) || !is_uploaded_file($image['tmp_name'])
        || !in_array($image['extension'], ['jpg', 'png', 'webp'], true)
        || !preg_match('/^(?:[a-f0-9]{32}|AureliaLuxe_[A-Za-z0-9-]+_[0-9]+)\.(?:jpg|png|webp)$/', $filename)
        || ($subdirectory !== null && ($kind !== 'products'
            || !preg_match('/^[A-Z0-9][A-Z0-9_-]{1,63}$/', $subdirectory)))) {
        throw new RuntimeException('The image upload was not valid.');
    }

    $relativeDirectory = 'uploads/' . $kind . ($subdirectory !== null ? '/' . $subdirectory : '');
    $absoluteDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $kind
        . ($subdirectory !== null ? DIRECTORY_SEPARATOR . $subdirectory : '');
    if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0755, true) && !is_dir($absoluteDirectory)) {
        throw new RuntimeException('The image upload folder could not be created.');
    }

    $destination = $absoluteDirectory . DIRECTORY_SEPARATOR . $filename;
    $reservedFile = @fopen($destination, 'x');
    if ($reservedFile === false) {
        if (file_exists($destination)) {
            return null;
        }
        throw new RuntimeException('The image upload folder could not be written to.');
    }
    fclose($reservedFile);
    if (!move_uploaded_file($image['tmp_name'], $destination)) {
        if (!unlink($destination)) {
            error_log('Auraliya could not remove an incomplete image upload: ' . $destination);
        }
        throw new RuntimeException('The image could not be saved. Check the uploads folder permissions.');
    }
    return $relativeDirectory . '/' . $filename;
}

function removeUploadedImage(string $relativePath): void
{
    if (!preg_match(
        '#^uploads/(?:products/(?:[a-f0-9]{32}\.(?:jpg|png|webp)|AureliaLuxe_[A-Za-z0-9-]+_[0-9]+\.(?:jpg|png|webp)|[A-Z0-9][A-Z0-9_-]{1,63}/AureliaLuxe_[A-Za-z0-9-]+_[0-9]+\.(?:jpg|png|webp))|profiles/[a-f0-9]{32}\.(?:jpg|png|webp))$#',
        $relativePath
    )) {
        return;
    }

    $root = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
    $path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
    if ($root === false || $path === false) {
        return;
    }
    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncasecmp($path, $prefix, strlen($prefix)) !== 0 || !is_file($path)) {
        return;
    }
    if (!unlink($path)) {
        error_log('Auraliya could not remove uploaded image: ' . $relativePath);
    }
}

function removeUploadedProductImageIfUnused(PDO $pdo, string $relativePath): void
{
    $statement = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM product_artworks WHERE image_path = :artwork_path)
            + (SELECT COUNT(*) FROM products WHERE image_path = :product_path)
            + (SELECT COUNT(*) FROM product_images WHERE image_path = :gallery_path)'
    );
    $statement->execute([
        'artwork_path' => $relativePath,
        'product_path' => $relativePath,
        'gallery_path' => $relativePath,
    ]);
    if ((int) $statement->fetchColumn() === 0) {
        removeUploadedImage($relativePath);
    }
}
