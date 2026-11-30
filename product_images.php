<?php

function getProductBlobSettings()
{
    $containerUrl = getenv('SHOP_BLOB_CONTAINER_URL');
    $uploadSas = getenv('SHOP_BLOB_UPLOAD_SAS');
    $parsedUrl = is_string($containerUrl) ? parse_url($containerUrl) : false;

    if (!is_string($containerUrl) || $containerUrl === ''
        || !is_array($parsedUrl) || ($parsedUrl['scheme'] ?? '') !== 'https'
        || empty($parsedUrl['host']) || !empty($parsedUrl['query'])
        || !empty($parsedUrl['fragment']) || !is_string($uploadSas)
        || trim($uploadSas, "? \t\n\r\0\x0B") === '') {
        throw new RuntimeException('Azure product image storage is not configured correctly.');
    }
    $containerPath = trim($parsedUrl['path'] ?? '', '/');
    if ($containerPath === '' || strpos($containerPath, '/') !== false) {
        throw new RuntimeException('The Azure Blob URL must point to a single container.');
    }

    return [
        'container_url' => rtrim($containerUrl, '/'),
        'upload_sas' => ltrim($uploadSas, '?')
    ];
}

function getProductImageUrl($imagePath)
{
    if (!is_string($imagePath) || !preg_match(
        '/\Aproducts\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/',
        $imagePath
    )) {
        throw new RuntimeException('The saved product image path is invalid.');
    }

    $containerUrl = getenv('SHOP_BLOB_CONTAINER_URL');
    $parsedUrl = is_string($containerUrl) ? parse_url($containerUrl) : false;
    if (!is_string($containerUrl) || !is_array($parsedUrl)
        || ($parsedUrl['scheme'] ?? '') !== 'https' || empty($parsedUrl['host'])
        || !empty($parsedUrl['query']) || !empty($parsedUrl['fragment'])) {
        throw new RuntimeException('Azure product image storage is not configured correctly.');
    }
    $containerPath = trim($parsedUrl['path'] ?? '', '/');
    if ($containerPath === '' || strpos($containerPath, '/') !== false) {
        throw new RuntimeException('The Azure Blob URL must point to a single container.');
    }

    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $imagePath)));
    return rtrim($containerUrl, '/') . '/' . $encodedPath;
}

function uploadProductImage($temporaryPath, $mimeType, $extension)
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required for product image uploads.');
    }

    $settings = getProductBlobSettings();
    $imagePath = 'products/' . bin2hex(random_bytes(16)) . '.' . $extension;
    $contents = file_get_contents($temporaryPath);
    if ($contents === false) {
        throw new RuntimeException('The uploaded product image could not be read.');
    }

    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $imagePath)));
    $url = $settings['container_url'] . '/' . $encodedPath . '?' . $settings['upload_sas'];
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('The Azure product image request could not be initialized.');
    }

    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => $contents,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'x-ms-blob-type: BlockBlob',
            'x-ms-version: 2023-11-03',
            'Content-Type: ' . $mimeType,
            'Content-Length: ' . strlen($contents)
        ]
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || $status !== 201) {
        error_log('Azure product image upload failed: HTTP ' . $status . ' ' . $curlError);
        throw new RuntimeException('The product image could not be uploaded to Azure Blob Storage.');
    }

    return $imagePath;
}

function deleteProductImage($imagePath)
{
    if (!is_string($imagePath) || !preg_match(
        '/\Aproducts\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/',
        $imagePath
    )) {
        throw new RuntimeException('The saved product image path is invalid.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required to remove product images.');
    }

    $settings = getProductBlobSettings();
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $imagePath)));
    $url = $settings['container_url'] . '/' . $encodedPath . '?' . $settings['upload_sas'];
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('The Azure product image request could not be initialized.');
    }

    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['x-ms-version: 2023-11-03']
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || !in_array($status, [202, 404], true)) {
        error_log('Azure product image removal failed: HTTP ' . $status . ' ' . $curlError);
        throw new RuntimeException('The previous product image could not be removed from Azure Blob Storage.');
    }
}
