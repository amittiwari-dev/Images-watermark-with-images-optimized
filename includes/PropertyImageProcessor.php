<?php
/**
 * PropertyImageProcessor
 * 
 * A secure, robust, and reusable image processing helper class built for Core PHP.
 * Handles validation, orientation fixing, resizing, alpha watermarking, and iterative
 * quality optimization to meet strict file-size limits (< 500 KB) using PHP GD.
 */

class PropertyImageProcessor {
    
    // Allowed image file configurations
    private static $allowedMIME = [
        'image/jpeg',
        'image/jpg', // Some environments report this
        'image/png',
        'image/webp'
    ];
    
    private static $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
    
    // Max width target for resizing
    private static $maxWidth = 1920;
    
    // Maximum file size limit for incoming upload (e.g. 20MB)
    private static $maxUploadSizeBytes = 20971520; // 20 MB

    // Compression quality steps (starts high, reduces iteratively if size exceeds target)
    private static $qualitySteps = [90, 85, 80, 75, 70, 65, 60];
    
    // Target file size (500 KB in bytes)
    private static $targetFileSizeBytes = 512000;

    /**
     * Process an uploaded file, apply optimization, resize, watermark, and save.
     * 
     * @param array $uploadedFile The single file array from $_FILES (e.g., $_FILES['image'] or normalized entry)
     * @param string $destinationFolder Path where the processed image should be saved
     * @param string|null $watermarkPath Path to the watermark PNG logo
     * @return array Status array conforming to requirements
     */
    public static function process($uploadedFile, $destinationFolder, $watermarkPath = null) {
        try {
            // 1. Basic validation
            $validation = self::validateFile($uploadedFile);
            if (!$validation['status']) {
                return $validation;
            }

            // Ensure destination directory exists and is writable
            if (!is_dir($destinationFolder)) {
                if (!mkdir($destinationFolder, 0755, true)) {
                    return [
                        'status' => false,
                        'message' => 'Failed to create destination folder or folder is not writable.'
                    ];
                }
            }

            // Generate clean, secure, random filename to prevent collisions and directory traversal
            $randomName = 'prop_' . bin2hex(random_bytes(8)) . '_' . time();
            $outputFilename = $randomName . '.jpg'; // Preferred output format
            $destinationFolder = rtrim($destinationFolder, '/\\') . '/';
            $finalPath = $destinationFolder . $outputFilename;

            $tmpPath = $uploadedFile['tmp_name'];
            $mimeType = mime_content_type($tmpPath);

            // 2. Load the source image into GD resource
            $image = self::loadImage($tmpPath, $mimeType);
            if (!$image) {
                return [
                    'status' => false,
                    'message' => 'Failed to load image resource. The file may be corrupted or invalid.'
                ];
            }

            // 3. Fix orientation using EXIF data (critical for mobile property photos)
            $image = self::fixOrientation($image, $tmpPath);

            // Get original dimensions
            $origWidth = imagesx($image);
            $origHeight = imagesy($image);

            // 4. Resize if dimensions are larger than 1920px wide
            if ($origWidth > self::$maxWidth) {
                $newWidth = self::$maxWidth;
                $newHeight = (int)(($newWidth / $origWidth) * $origHeight);
                
                $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
                
                // Set alpha blending & save alpha just in case
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                
                imagecopyresampled($resizedImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
                imagedestroy($image);
                $image = $resizedImage;
                
                // Update dimensions
                $origWidth = $newWidth;
                $origHeight = $newHeight;
            }

            // 5. Apply watermark if provided
            if ($watermarkPath && file_exists($watermarkPath)) {
                $image = self::applyWatermark($image, $watermarkPath, $origWidth, $origHeight);
            }

            // 6. Iteratively compress and save to reach target size (< 500 KB)
            $savedSuccessfully = false;
            $finalQuality = 90;
            $fileSize = 0;
            
            foreach (self::$qualitySteps as $quality) {
                $finalQuality = $quality;
                
                // Clear state of the output path to get fresh size calculation
                if (file_exists($finalPath)) {
                    unlink($finalPath);
                }

                // Save as JPEG with current quality step
                if (imagejpeg($image, $finalPath, $quality)) {
                    clearstatcache();
                    $fileSize = filesize($finalPath);
                    if ($fileSize < self::$targetFileSizeBytes) {
                        $savedSuccessfully = true;
                        break; // Goal reached!
                    }
                }
            }

            // If still larger than 500KB after trying quality 60, we keep the quality 60 version
            if (!$savedSuccessfully && file_exists($finalPath)) {
                $savedSuccessfully = true;
                clearstatcache();
                $fileSize = filesize($finalPath);
            }

            // Free up the main GD image resource to prevent memory leaks
            imagedestroy($image);

            if ($savedSuccessfully) {
                return [
                    'status' => true,
                    'filename' => $outputFilename,
                    'path' => $finalPath,
                    'size' => $fileSize,
                    'width' => $origWidth,
                    'height' => $origHeight
                ];
            } else {
                return [
                    'status' => false,
                    'message' => 'Failed to save or optimize the processed image.'
                ];
            }

        } catch (Exception $e) {
            return [
                'status' => false,
                'message' => 'An unexpected error occurred during processing: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Normalizes the PHP $_FILES array structure for standard batch processing.
     * Converts $_FILES['images'] structure (array of arrays) to an array of single file arrays.
     *
     * @param array $files The raw $_FILES array (e.g. $_FILES['property_images'])
     * @return array List of normalized file structures
     */
    public static function normalize(array $files) {
        $normalized = [];
        
        // Check if it is a single file format
        if (!isset($files['name']) || !is_array($files['name'])) {
            if (isset($files['name']) && !empty($files['name'])) {
                return [$files];
            }
            return [];
        }

        // Loop and build normal structure
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            // Skip empty file records
            if (empty($files['name'][$i])) {
                continue;
            }
            $normalized[] = [
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i],
            ];
        }

        return $normalized;
    }

    /**
     * Validate the file upload array.
     */
    private static function validateFile($file) {
        if (!$file || !isset($file['error']) || !isset($file['tmp_name'])) {
            return ['status' => false, 'message' => 'No file upload details provided.'];
        }

        // Check PHP upload error code
        if ($file['error'] !== UPLOAD_ERR_OK) {
            switch ($file['error']) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    return ['status' => false, 'message' => 'Uploaded file size exceeds server limits.'];
                case UPLOAD_ERR_PARTIAL:
                    return ['status' => false, 'message' => 'The file was only partially uploaded.'];
                case UPLOAD_ERR_NO_FILE:
                    return ['status' => false, 'message' => 'No file was uploaded.'];
                default:
                    return ['status' => false, 'message' => 'Unknown upload error (code: ' . $file['error'] . ').'];
            }
        }

        // Size check before starting expensive processing
        if ($file['size'] > self::$maxUploadSizeBytes) {
            return ['status' => false, 'message' => 'File is too large. Maximum allowed size is 20MB.'];
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            return ['status' => false, 'message' => 'Invalid upload origin. Security check failed.'];
        }

        // Extension check
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::$allowedExtensions)) {
            return ['status' => false, 'message' => 'Invalid file extension. Supported extensions are: ' . implode(', ', self::$allowedExtensions)];
        }

        // Deep MIME type check with robust fallback for Windows/XAMPP temp file quirks
        $mime = @mime_content_type($file['tmp_name']);
        if (!$mime || $mime === 'application/octet-stream') {
            $imageInfo = @getimagesize($file['tmp_name']);
            if ($imageInfo && isset($imageInfo['mime'])) {
                $mime = $imageInfo['mime'];
            } else {
                $mime = $file['type'];
            }
        }
        if (!in_array($mime, self::$allowedMIME)) {
            return ['status' => false, 'message' => 'Invalid file content. Allowed MIME types: JPEG, PNG, WEBP.'];
        }

        // Corrupted file / image check using getimagesize
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            return ['status' => false, 'message' => 'The uploaded file is not a valid image.'];
        }

        return ['status' => true];
    }

    /**
     * Correct orientation for JPEG images captured on mobile devices.
     */
    private static function fixOrientation($image, $filePath) {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        // Quietly read EXIF to prevent warnings on non-exif images
        $exif = @exif_read_data($filePath);
        if (empty($exif['Orientation'])) {
            return $image;
        }

        $rotated = $image;
        switch ($exif['Orientation']) {
            case 3:
                $rotated = imagerotate($image, 180, 0);
                imagedestroy($image);
                break;
            case 6:
                $rotated = imagerotate($image, -90, 0);
                imagedestroy($image);
                break;
            case 8:
                $rotated = imagerotate($image, 90, 0);
                imagedestroy($image);
                break;
        }
        return $rotated;
    }

    /**
     * Load image based on extension/MIME type.
     */
    private static function loadImage($filePath, $mimeType) {
        switch ($mimeType) {
            case 'image/jpeg':
            case 'image/jpg':
                return @imagecreatefromjpeg($filePath);
            case 'image/png':
                $img = @imagecreatefrompng($filePath);
                if ($img) {
                    imagepalettetotruecolor($img); // Convert to truecolor
                }
                return $img;
            case 'image/webp':
                return @imagecreatefromwebp($filePath);
            default:
                return null;
        }
    }

    /**
     * Resize, adjust opacity (30%), and draw a watermark logo on the main image.
     */
    private static function applyWatermark($mainImage, $watermarkPath, $mainWidth, $mainHeight) {
        // Identify and load watermark image
        $watermarkMime = mime_content_type($watermarkPath);
        $watermark = self::loadImage($watermarkPath, $watermarkMime);
        if (!$watermark) {
            return $mainImage; // If watermark fails to load, proceed without it
        }

        $wOrigWidth = imagesx($watermark);
        $wOrigHeight = imagesy($watermark);

        // Calculate proportional size: watermark width should be 20% of main image width
        $wTargetWidth = (int)($mainWidth * 0.20);
        if ($wTargetWidth < 100) $wTargetWidth = 100; // Minimum width boundary
        if ($wTargetWidth > $mainWidth) $wTargetWidth = $mainWidth - 40; // Max boundary

        // Calculate height keeping aspect ratio
        $wTargetHeight = (int)(($wTargetWidth / $wOrigWidth) * $wOrigHeight);

        // Create transparent canvas for resized watermark
        $resizedWatermark = imagecreatetruecolor($wTargetWidth, $wTargetHeight);
        imagealphablending($resizedWatermark, false);
        imagesavealpha($resizedWatermark, true);

        // Resize the watermark
        imagecopyresampled(
            $resizedWatermark, $watermark,
            0, 0, 0, 0,
            $wTargetWidth, $wTargetHeight, $wOrigWidth, $wOrigHeight
        );

        // Apply 30% Opacity filter manually to the resized watermark pixels
        imagealphablending($resizedWatermark, false);
        imagesavealpha($resizedWatermark, true);
        
        for ($x = 0; $x < $wTargetWidth; $x++) {
            for ($y = 0; $y < $wTargetHeight; $y++) {
                $color = imagecolorat($resizedWatermark, $x, $y);
                $alpha = ($color >> 24) & 0xFF;

                // GD transparent value ranges from 0 (fully opaque) to 127 (fully transparent)
                // We want to scale the opaque part down to 30% opacity
                // Formula: new transparent levels = 127 - (original opacity strength * 0.3)
                $newAlpha = 127 - ((127 - $alpha) * 0.3);
                $newAlpha = max(0, min(127, $newAlpha));

                $r = ($color >> 16) & 0xFF;
                $g = ($color >> 8) & 0xFF;
                $b = $color & 0xFF;

                $newColor = imagecolorallocatealpha($resizedWatermark, $r, $g, $b, (int)$newAlpha);
                imagesetpixel($resizedWatermark, $x, $y, $newColor);
            }
        }

        // Calculate bottom right coordinates (20px margin from bottom and right)
        $destX = $mainWidth - $wTargetWidth - 20;
        $destY = $mainHeight - $wTargetHeight - 20;

        // Overlay watermark onto the main image
        imagealphablending($mainImage, true); // Keep alpha blending true for source
        imagecopy($mainImage, $resizedWatermark, $destX, $destY, 0, 0, $wTargetWidth, $wTargetHeight);

        // Clean up resources
        imagedestroy($watermark);
        imagedestroy($resizedWatermark);

        return $mainImage;
    }
}
