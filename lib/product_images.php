<?php
/**
 * Validate and store the gallery selected by either product form.
 * Only files from this request are removed if saving a batch fails.
 */
function uploadProductImages(?array $files, string $directory): array
{
    if (!$files) return [];
    if (!isset($files['name']) || !is_array($files['name'])) {
        throw new RuntimeException('Please select the product images again.');
    }
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    $validated = [];
    foreach ($files['name'] as $index => $name) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('An uploaded image failed. Please select it again.');
        if (($files['size'][$index] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Each image must not exceed 5 MB.');
        $temporary = $files['tmp_name'][$index] ?? '';
        if (!is_uploaded_file($temporary)) throw new RuntimeException('The uploaded image is invalid. Please select it again.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
        if (!isset($extensions[$mime])) throw new RuntimeException('Only JPG, PNG, WEBP, or GIF images are accepted.');
        $validated[$index] = [$temporary, $extensions[$mime]];
    }
    $paths = [];
    $saved = [];
    try {
        foreach ($validated as $index => [$temporary,$extension]) {
            $filename = 'product_'.time().'_'.bin2hex(random_bytes(8)).'.'.$extension;
            $destination = rtrim($directory,'/\\').DIRECTORY_SEPARATOR.$filename;
            if (!move_uploaded_file($temporary,$destination)) throw new RuntimeException('Unable to save one of the selected images.');
            $saved[] = $destination;
            $paths[$index] = 'assets/images/'.$filename;
        }
    } catch (Throwable $error) {
        foreach ($saved as $path) if (is_file($path)) unlink($path);
        throw $error;
    }
    return $paths;
}

