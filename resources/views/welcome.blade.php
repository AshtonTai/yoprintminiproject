@extends('layouts.app')

@section('title', 'File Uploads')

@section('content')
    <div class="container py-4">

        <!-- Upload Section -->
        <div class="upload-section mb-4">
            <div class="upload-wrapper">
                <div class="file-input-area" id="dropZone">
                    <input type="file" id="fileInput" accept=".csv" class="form-control" style="display: none;">
                    <div class="file-input-text">
                        <span id="fileNameDisplay">Select file/Drag and drop</span>
                    </div>
                </div>
                <button type="button" id="uploadBtn" class="btn-upload">
                    Upload File
                </button>
            </div>
        </div>

        <!-- Table Section -->
        <div class="table-section">
            <table class="uploads-table" id="uploadsTable">
                <thead>
                <tr>
                    <th class="sortable" data-sort="time">
                        Time
                    </th>
                    <th class="sortable" data-sort="name">
                        File Name
                    </th>
                    <th>
                        Status
                    </th>
                </tr>
                </thead>
                <tbody id="uploadsBody">
                </tbody>
            </table>
            <div id="emptyState" class="empty-state">
                <p>No uploads yet</p>
            </div>
        </div>

    </div>
@endsection

@push('scripts')
    <script>
        const fileInput = document.getElementById('fileInput');
        const fileNameDisplay = document.getElementById('fileNameDisplay');
        const dropZone = document.getElementById('dropZone');
        const uploadBtn = document.getElementById('uploadBtn');

        // Click on drop zone to trigger file input
        dropZone.addEventListener('click', () => fileInput.click());

        // Update display when file selected
        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                fileNameDisplay.textContent = e.target.files[0].name;
            } else {
                fileNameDisplay.textContent = 'Select file/Drag and drop';
            }
        });

        // Drag and drop handlers
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, unhighlight, false);
        });

        function highlight(e) {
            dropZone.classList.add('dragover');
        }

        function unhighlight(e) {
            dropZone.classList.remove('dragover');
        }

        dropZone.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files.length > 0) {
                fileInput.files = files;
                fileNameDisplay.textContent = files[0].name;
            }
        }

        // Upload button handler
        uploadBtn.addEventListener('click', async () => {
            if (!fileInput.files[0]) {
                alert('Please select a file first');
                return;
            }

            const formData = new FormData();
            formData.append('file', fileInput.files[0]);

            uploadBtn.disabled = true;
            uploadBtn.textContent = 'Uploading...';

            try {
                const response = await fetch('/api/uploads', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                const result = await response.json();

                if (response.ok) {
                    addUploadRow(result);
                    fileInput.value = '';
                    fileNameDisplay.textContent = 'Select file/Drag and drop';
                    document.getElementById('emptyState').style.display = 'none';
                } else {
                    alert(result.message || 'Upload failed');
                }
            } catch (error) {
                console.error('Error:', error);
                alert('An error occurred while uploading');
            } finally {
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            }
        });

        // Pusher integration
        const pusher = new Pusher('YOUR_APP_KEY', {
            cluster: 'mt1',
            encrypted: true
        });

        const channel = pusher.subscribe('uploads');

        channel.bind('status.changed', function(data) {
            updateRowStatus(data.upload_id, data.status);
        });

        function addUploadRow(upload) {
            const tbody = document.getElementById('uploadsBody');
            const row = document.createElement('tr');

            const uploadId = upload.upload_id || upload.id;
            row.id = `upload-${uploadId}`;

            const createdAt = upload.created_at;
            const timeStr = formatDateTime(createdAt);
            const relativeStr = formatRelativeTime(createdAt);

            const fileName = upload.original_name || upload.file_name || 'Unknown File';
            const status = upload.status || 'pending';

            row.innerHTML = `
        <td class="time-cell">
            ${timeStr}<br/>
            <span class="relative-time">(${relativeStr})</span>
        </td>
        <td>${escapeHtml(fileName)}</td>
        <td class="status-${status}">${status}</td>
    `;

            tbody.insertBefore(row, tbody.firstChild);
        }

        function updateRowStatus(uploadId, newStatus) {
            const row = document.getElementById(`upload-${uploadId}`);
            if (row) {
                const statusCell = row.cells[2];
                statusCell.className = `status-${newStatus}`;
                statusCell.textContent = newStatus;
            }
        }

        function formatDateTime(dateInput) {
            if (!dateInput) {
                return '—';
            }

            const date = new Date(dateInput);

            if (isNaN(date.getTime())) {
                console.warn('Invalid date received:', dateInput);
                return 'Invalid date';
            }

            const months = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
            const month = months[date.getMonth()];
            const day = date.getDate();
            const year = date.getFullYear().toString().slice(-2);
            let hours = date.getHours();
            const minutes = date.getMinutes().toString().padStart(2, '0');
            const ampm = hours >= 12 ? 'pm' : 'am';
            hours = hours % 12;
            hours = hours ? hours : 12;

            return `${year}-${month}-${day} ${hours}:${minutes}${ampm}`;
        }

        function formatRelativeTime(dateInput) {
            if (!dateInput) {
                return 'just now';
            }

            const date = new Date(dateInput);

            if (isNaN(date.getTime())) {
                return 'unknown';
            }

            const seconds = Math.floor((new Date() - date) / 1000);

            if (seconds < 60) return 'just now';
            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `${hours} hour${hours > 1 ? 's' : ''} ago`;
            const days = Math.floor(hours / 24);
            return `${days} day${days > 1 ? 's' : ''} ago`;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        async function loadUploads() {
            try {
                const response = await fetch('/api/uploads');
                const uploads = await response.json();

                if (uploads.length > 0) {
                    uploads.forEach(upload => addUploadRow(upload));
                } else {
                    document.getElementById('emptyState').style.display = 'block';
                }
            } catch (error) {
                console.error('Error loading uploads:', error);
            }
        }
        loadUploads();
    </script>
@endpush
