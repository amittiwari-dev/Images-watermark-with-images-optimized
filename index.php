<?php
require_once 'includes/PropertyImageProcessor.php';

// Auto-generate watermark if it doesn't exist
$watermarkPath = 'assets/images/watermark.png';
if (!file_exists($watermarkPath)) {
    $watermarkDir = dirname($watermarkPath);
    if (!is_dir($watermarkDir)) {
        mkdir($watermarkDir, 0755, true);
    }
    // Generate a sleek 320x90 watermark PNG with text
    $wImg = imagecreatetruecolor(320, 90);
    imagealphablending($wImg, false);
    $trans = imagecolorallocatealpha($wImg, 0, 0, 0, 127);
    imagefill($wImg, 0, 0, $trans);
    imagesavealpha($wImg, true);
    
    // Draw badge background (dark slate bubble)
    imagealphablending($wImg, true);
    $bgCol = imagecolorallocatealpha($wImg, 15, 23, 42, 40); // Transparent Slate 900
    imagefilledrectangle($wImg, 10, 10, 310, 80, $bgCol);
    
    // Draw border
    $borderCol = imagecolorallocatealpha($wImg, 99, 102, 241, 80); // Indigo 500
    imagerectangle($wImg, 10, 10, 310, 80, $borderCol);
    
    // Draw text badges (built-in font 5 and 3)
    $textCol = imagecolorallocate($wImg, 255, 255, 255);
    $subCol = imagecolorallocate($wImg, 165, 180, 252); // Indigo 300
    
    imagestring($wImg, 5, 45, 25, "ESTATE PORTAL PRO", $textCol);
    imagestring($wImg, 3, 85, 50, "VERIFIED WATERMARK", $subCol);
    
    imagepng($wImg, $watermarkPath);
    imagedestroy($wImg);
}

// Convert bytes to human readable format
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

$uploadResults = [];
$destination = 'uploads/property';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') || (isset($_GET['ajax']) && $_GET['ajax'] == 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['property_images'])) {
    $files = PropertyImageProcessor::normalize($_FILES['property_images']);
    
    foreach ($files as $file) {
        $originalSize = $file['size'];
        
        // Read original image dimension safely before processing
        $originalWidth = 0;
        $originalHeight = 0;
        if ($file['error'] === UPLOAD_ERR_OK && file_exists($file['tmp_name'])) {
            $originalInfo = @getimagesize($file['tmp_name']);
            if ($originalInfo) {
                $originalWidth = $originalInfo[0];
                $originalHeight = $originalInfo[1];
            }
        }
        
        $startTime = microtime(true);
        $result = PropertyImageProcessor::process($file, $destination, $watermarkPath);
        $endTime = microtime(true);
        $duration = round(($endTime - $startTime) * 1000, 2); // Milliseconds
        
        if ($result['status']) {
            $savedBytes = $originalSize - $result['size'];
            $ratio = $originalSize > 0 ? round(($savedBytes / $originalSize) * 100, 1) : 0;
            
            $uploadResults[] = [
                'status' => true,
                'name' => $file['name'],
                'orig_size' => $originalSize,
                'orig_size_formatted' => formatBytes($originalSize),
                'orig_w' => $originalWidth,
                'orig_h' => $originalHeight,
                'new_name' => $result['filename'],
                'new_path' => $result['path'],
                'new_size' => $result['size'],
                'new_size_formatted' => formatBytes($result['size']),
                'new_w' => $result['width'],
                'new_h' => $result['height'],
                'ratio' => $ratio,
                'duration' => $duration
            ];
        } else {
            $uploadResults[] = [
                'status' => false,
                'name' => $file['name'],
                'message' => $result['message']
            ];
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($uploadResults);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estate Upload - Pro Real Estate Image Optimizer & Watermarker</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-gradient: linear-gradient(135deg, #090d16 0%, #111827 50%, #0c101d 100%);
            --panel-bg: rgba(17, 24, 39, 0.75);
            --border-light: rgba(255, 255, 255, 0.08);
            --border-hover: rgba(99, 102, 241, 0.4);
            --primary: #6366f1;
            --primary-glow: rgba(99, 102, 241, 0.25);
            --primary-hover: #4f46e5;
            --secondary: #06b6d4;
            --success: #10b981;
            --error: #ef4444;
            --text-main: #f3f4f6;
            --text-muted: #9ca3af;
            --font-display: 'Outfit', sans-serif;
            --font-body: 'Plus Jakarta Sans', sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--bg-gradient);
            color: var(--text-main);
            font-family: var(--font-body);
            min-height: 100vh;
            padding: 2rem 1.5rem;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .container {
            width: 100%;
            max-width: 1200px;
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        header {
            text-align: center;
            margin-bottom: 1rem;
        }

        header h1 {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(to right, #ffffff, #a5b4fc, #818cf8);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 0.5rem;
            letter-spacing: -0.02em;
        }

        header p {
            color: var(--text-muted);
            font-size: 1rem;
            max-width: 600px;
            margin: 0 auto;
        }

        .upload-section {
            background: var(--panel-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-light);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            transition: all 0.3s ease;
        }

        /* Drag & Drop Zone */
        .drag-zone {
            border: 2px dashed var(--border-light);
            border-radius: 16px;
            padding: 3rem 2rem;
            text-align: center;
            cursor: pointer;
            position: relative;
            background: rgba(255, 255, 255, 0.02);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }

        .drag-zone:hover, .drag-zone.dragover {
            border-color: var(--primary);
            background: rgba(99, 102, 241, 0.04);
            box-shadow: inset 0 0 15px rgba(99, 102, 241, 0.08);
        }

        .drag-zone input[type="file"] {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .upload-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: inline-block;
            transition: transform 0.3s ease;
            color: var(--primary);
        }

        .drag-zone:hover .upload-icon {
            transform: translateY(-5px);
        }

        .drag-zone h3 {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .drag-zone p {
            color: var(--text-muted);
            font-size: 0.875rem;
        }

        .btn-submit {
            display: block;
            width: 100%;
            margin-top: 1.5rem;
            padding: 1rem 2rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-hover) 100%);
            border: none;
            border-radius: 12px;
            color: #fff;
            font-family: var(--font-display);
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 4px 15px var(--primary-glow);
            transition: all 0.25s ease;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4);
        }

        .btn-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Results Area */
        .results-section {
            background: var(--panel-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-light);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            display: none; /* Shown dynamically when results are available */
        }

        .section-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-title::before {
            content: '';
            display: inline-block;
            width: 4px;
            height: 24px;
            background: var(--primary);
            border-radius: 2px;
        }

        .results-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        .result-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-light);
            border-radius: 16px;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
            transition: border-color 0.3s ease;
            animation: fadeIn 0.4s ease-out forwards;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .result-card:hover {
            border-color: rgba(255, 255, 255, 0.15);
        }

        .result-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1px solid var(--border-light);
            padding-bottom: 0.75rem;
        }

        .result-title {
            font-family: var(--font-display);
            font-weight: 600;
            font-size: 1.1rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 70%;
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-success {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .status-error {
            background: rgba(239, 68, 68, 0.1);
            color: var(--error);
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .result-body {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        @media (min-width: 768px) {
            .result-body {
                grid-template-columns: 1.5fr 1fr;
            }
        }

        .comparison-table {
            width: 100%;
            border-collapse: collapse;
        }

        .comparison-table th, .comparison-table td {
            padding: 0.75rem 1rem;
            text-align: left;
            font-size: 0.875rem;
        }

        .comparison-table th {
            color: var(--text-muted);
            font-weight: 500;
            border-bottom: 1px solid var(--border-light);
        }

        .comparison-table td {
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
        }

        .saving-badge {
            background: rgba(6, 182, 212, 0.1);
            color: var(--secondary);
            border: 1px solid rgba(6, 182, 212, 0.2);
            padding: 0.15rem 0.5rem;
            border-radius: 4px;
            font-weight: 600;
            margin-left: 0.5rem;
        }

        .preview-pane {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            border: 1px solid var(--border-light);
            border-radius: 12px;
            background: rgba(0, 0, 0, 0.2);
            overflow: hidden;
            position: relative;
            min-height: 200px;
        }

        .preview-img {
            max-width: 100%;
            max-height: 250px;
            object-fit: contain;
            display: block;
            transition: transform 0.3s ease;
        }

        .preview-pane:hover .preview-img {
            transform: scale(1.03);
        }

        .btn-view {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: rgba(17, 24, 39, 0.85);
            border: 1px solid var(--border-light);
            padding: 0.4rem 0.8rem;
            border-radius: 6px;
            color: #fff;
            text-decoration: none;
            font-size: 0.75rem;
            font-weight: 600;
            backdrop-filter: blur(4px);
            transition: background 0.2s;
        }

        .btn-view:hover {
            background: var(--primary);
            border-color: var(--primary);
        }

        .watermark-note {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 1rem;
            background: rgba(99, 102, 241, 0.05);
            border: 1px solid rgba(99, 102, 241, 0.1);
            padding: 0.85rem 1rem;
            border-radius: 8px;
            font-size: 0.85rem;
            color: #c7d2fe;
        }

        .watermark-badge {
            background: var(--primary);
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 700;
        }

        /* Files list placeholder */
        .selected-files-list {
            margin-top: 1rem;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .selected-file-item {
            background: rgba(255, 255, 255, 0.03);
            border: 1px dashed var(--border-light);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.85rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            animation: fadeIn 0.2s ease-out;
        }

        .selected-file-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 80%;
            color: #e5e7eb;
        }

        .selected-file-size {
            color: var(--text-muted);
        }

        /* AJAX loading animation */
        .progress-overlay {
            display: none;
            margin-top: 1.5rem;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-light);
            padding: 1.5rem;
            border-radius: 12px;
            text-align: center;
        }

        .spinner {
            display: inline-block;
            width: 40px;
            height: 40px;
            border: 3px solid rgba(99, 102, 241, 0.2);
            border-radius: 50%;
            border-top-color: var(--primary);
            animation: spin 1s ease-in-out infinite;
            margin-bottom: 0.75rem;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .progress-text {
            font-family: var(--font-display);
            font-size: 1.1rem;
            font-weight: 500;
            color: #e5e7eb;
        }

        .progress-subtext {
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-top: 0.25rem;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            display: none;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: var(--error);
        }

        /* Collapse button for upload section once uploaded */
        .btn-upload-more {
            display: none;
            margin: 1.5rem auto 0;
            padding: 0.75rem 1.5rem;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border-light);
            border-radius: 8px;
            color: var(--text-main);
            font-weight: 500;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-upload-more:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.2);
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Property Image Processor</h1>
            <p>Smart Core PHP optimization library. Upload property listings images to optimize down to &lt; 500 KB, dynamically overlay watermarks with transparency, and secure folder structure.</p>
        </header>

        <section class="upload-section" id="upload-panel">
            <h2 class="section-title">Upload Gallery Images</h2>
            
            <div class="alert alert-error" id="error-alert"></div>

            <form action="" method="POST" enctype="multipart/form-data" id="upload-form">
                <div class="drag-zone" id="drag-zone">
                    <span class="upload-icon">✦</span>
                    <h3>Drag & drop property images</h3>
                    <p>Supported: JPG, JPEG, PNG, WEBP (Max 20MB per file)</p>
                    <input type="file" name="property_images[]" id="file-input" multiple accept="image/*">
                </div>
                
                <div class="selected-files-list" id="selected-files"></div>

                <div class="watermark-note">
                    <span class="watermark-badge">Watermark Auto-Applied</span>
                    <span>An elegant company logo (30% opacity) will be added to the bottom-right corner.</span>
                </div>

                <button type="submit" class="btn-submit" id="btn-submit">Process & Optimize Images</button>
            </form>

            <div class="progress-overlay" id="progress-overlay">
                <div class="spinner"></div>
                <div class="progress-text">Processing Images...</div>
                <div class="progress-subtext">Iteratively compressing and applying transparent watermarks under 500 KB limits.</div>
            </div>
        </section>

        <section class="results-section" id="results-panel">
            <h2 class="section-title">Processing Performance Report</h2>
            <div class="results-grid" id="results-grid">
                <!-- Dynamic cards loaded via AJAX -->
            </div>
            <button type="button" class="btn-upload-more" id="btn-upload-more">← Upload More Images</button>
        </section>
    </div>

    <script>
        const dragZone = document.getElementById('drag-zone');
        const fileInput = document.getElementById('file-input');
        const selectedFilesDiv = document.getElementById('selected-files');
        const uploadForm = document.getElementById('upload-form');
        const btnSubmit = document.getElementById('btn-submit');
        const progressOverlay = document.getElementById('progress-overlay');
        const resultsPanel = document.getElementById('results-panel');
        const resultsGrid = document.getElementById('results-grid');
        const uploadPanel = document.getElementById('upload-panel');
        const errorAlert = document.getElementById('error-alert');
        const btnUploadMore = document.getElementById('btn-upload-more');

        // Store selected files in array to handle multiple drops correctly
        let fileQueue = [];

        // Drag events
        ['dragenter', 'dragover'].forEach(eventName => {
            dragZone.addEventListener(eventName, (e) => {
                e.preventDefault();
                dragZone.classList.add('dragover');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dragZone.addEventListener(eventName, (e) => {
                e.preventDefault();
                dragZone.classList.remove('dragover');
            }, false);
        });

        // Add files from selection dialogue
        fileInput.addEventListener('change', () => {
            for (let file of fileInput.files) {
                fileQueue.push(file);
            }
            updateSelectedList();
        });

        // Add files from drop zone
        dragZone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            for (let file of dt.files) {
                // Ensure only images are loaded in queue
                if (file.type.startsWith('image/')) {
                    fileQueue.push(file);
                }
            }
            updateSelectedList();
        });

        function updateSelectedList() {
            selectedFilesDiv.innerHTML = '';
            errorAlert.style.display = 'none';

            if (fileQueue.length === 0) return;

            fileQueue.forEach((file, index) => {
                const item = document.createElement('div');
                item.className = 'selected-file-item';
                
                const sizeStr = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
                
                item.innerHTML = `
                    <span class="selected-file-name">${file.name}</span>
                    <span class="selected-file-size">${sizeStr} (${file.type || 'unknown type'})</span>
                `;
                selectedFilesDiv.appendChild(item);
            });
        }

        // AJAX Form Submission
        uploadForm.addEventListener('submit', (e) => {
            e.preventDefault();
            
            if (fileQueue.length === 0) {
                showError('Please drag & drop or select images before processing.');
                return;
            }

            // Show progress loading
            uploadForm.style.display = 'none';
            progressOverlay.style.display = 'block';
            errorAlert.style.display = 'none';
            btnSubmit.disabled = true;

            // Prepare formData
            const formData = new FormData();
            fileQueue.forEach(file => {
                formData.append('property_images[]', file);
            });

            // Send via fetch API
            fetch('index.php?ajax=1', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('HTTP error status: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                progressOverlay.style.display = 'none';
                btnSubmit.disabled = false;
                
                if (!data || data.length === 0) {
                    showError('No images were processed. Ensure file formats are valid and under limits.');
                    uploadForm.style.display = 'block';
                    return;
                }

                // Render results dynamically
                renderResults(data);
            })
            .catch(error => {
                console.error('Error details:', error);
                progressOverlay.style.display = 'none';
                uploadForm.style.display = 'block';
                btnSubmit.disabled = false;
                showError('Image processing failed: ' + error.message);
            });
        });

        function showError(msg) {
            errorAlert.textContent = msg;
            errorAlert.style.display = 'block';
        }

        function renderResults(results) {
            resultsGrid.innerHTML = '';
            
            results.forEach(res => {
                const card = document.createElement('div');
                card.className = 'result-card';
                
                if (res.status) {
                    // Check if it's smaller or larger (for compression percentage badge styling)
                    const isSaving = res.ratio >= 0;
                    const ratioBadgeColor = isSaving ? 'var(--secondary)' : 'var(--error)';
                    const ratioPrefix = isSaving ? '-' : '+';
                    
                    card.innerHTML = `
                        <div class="result-header">
                            <div class="result-title" title="${escapeHtml(res.name)}">${escapeHtml(res.name)}</div>
                            <span class="status-badge status-success">Optimized</span>
                        </div>
                        <div class="result-body">
                            <div class="stats-panel">
                                <table class="comparison-table">
                                    <thead>
                                        <tr>
                                            <th>Metric</th>
                                            <th>Before</th>
                                            <th>After</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong>File Size</strong></td>
                                            <td>${res.orig_size_formatted}</td>
                                            <td>
                                                <strong>${res.new_size_formatted}</strong>
                                                <span class="saving-badge" style="background: ${ratioBadgeColor}15; color: ${ratioBadgeColor}; border-color: ${ratioBadgeColor}20;">
                                                    ${ratioPrefix}${Math.abs(res.ratio)}%
                                                </span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td><strong>Dimensions</strong></td>
                                            <td>${res.orig_w} × ${res.orig_h} px</td>
                                            <td>${res.new_w} × ${res.new_h} px</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Saved Path</strong></td>
                                            <td colspan="2" style="font-family: monospace; font-size: 0.75rem; color: #a5b4fc; word-break: break-all;">
                                                ${escapeHtml(res.new_path)}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td><strong>Process Time</strong></td>
                                            <td colspan="2">${res.duration} ms</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="preview-pane">
                                <img src="${res.new_path}?v=${Date.now()}" alt="Optimized Preview" class="preview-img">
                                <a href="${res.new_path}" target="_blank" class="btn-view">View Fullscreen</a>
                            </div>
                        </div>
                    `;
                } else {
                    card.innerHTML = `
                        <div class="result-header">
                            <div class="result-title" title="${escapeHtml(res.name)}">${escapeHtml(res.name)}</div>
                            <span class="status-badge status-error">Failed</span>
                        </div>
                        <div class="result-body" style="grid-template-columns: 1fr;">
                            <div style="color: var(--error); font-weight: 500;">
                                Error: ${escapeHtml(res.message)}
                            </div>
                        </div>
                    `;
                }
                
                resultsGrid.appendChild(card);
            });

            // Hide upload, show report panel
            uploadPanel.style.display = 'none';
            resultsPanel.style.display = 'block';
            btnUploadMore.style.display = 'block';
            
            // Clear upload queue and input fields
            fileQueue = [];
            fileInput.value = '';
            selectedFilesDiv.innerHTML = '';
        }

        // Action to go back and upload more
        btnUploadMore.addEventListener('click', () => {
            resultsPanel.style.display = 'none';
            uploadForm.style.display = 'block';
            uploadPanel.style.display = 'block';
        });

        function escapeHtml(text) {
            if (!text) return '';
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }
    </script>
</body>
</html>
