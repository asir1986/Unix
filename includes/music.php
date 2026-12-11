<?php
declare(strict_types=1);

/**
 * Music upload helpers shared by staff and audio-partner pages.
 * Audio is stored outside executable PHP paths and is served only after authorization.
 */
const MUSIC_MAX_FILE_BYTES = 30 * 1024 * 1024;
const MUSIC_ALLOWED_EXTENSIONS = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'];
const MUSIC_ALLOWED_MIMES = [
    'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
    'audio/ogg', 'application/ogg', 'audio/mp4', 'audio/x-m4a',
    'audio/aac', 'audio/flac', 'audio/x-flac', 'video/mp4', 'application/octet-stream'
];

function music_upload_error(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A file exceeds the server upload limit.',
        UPLOAD_ERR_PARTIAL => 'A file was only partially uploaded.',
        UPLOAD_ERR_NO_FILE => 'Choose at least one audio file.',
        default => 'An upload error occurred. Please try again.'
    };
}

function music_normalize_files(array $files): array
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return [];
    }
    $normalized = [];
    foreach ($files['name'] as $i => $name) {
        $normalized[] = [
            'name' => (string) $name,
            'type' => (string) ($files['type'][$i] ?? ''),
            'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
            'error' => (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($files['size'][$i] ?? 0),
        ];
    }
    return array_values(array_filter($normalized, static fn(array $f): bool => $f['error'] !== UPLOAD_ERR_NO_FILE || $f['name'] !== ''));
}

function music_validate_upload(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(music_upload_error($file['error']));
    }
    if ($file['size'] < 1 || $file['size'] > MUSIC_MAX_FILE_BYTES) {
        throw new RuntimeException('Each audio file must be between 1 byte and 30 MB.');
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, MUSIC_ALLOWED_EXTENSIONS, true)) {
        throw new RuntimeException('Unsupported audio format: ' . $file['name']);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
    if (!in_array($mime, MUSIC_ALLOWED_MIMES, true)) {
        throw new RuntimeException('The file does not appear to be a supported audio file: ' . $file['name']);
    }
    return $extension;
}

function music_store_files(
    PDO $pdo,
    array $files,
    array $metadata,
    array $actor,
    string $source,
    ?int $partnerId,
    string $status
): int {
    if (!in_array($source, ['admin', 'partner'], true) || !in_array($status, ['active', 'pending'], true)) {
        throw new InvalidArgumentException('Invalid music workflow state.');
    }
    if (!$files) {
        throw new RuntimeException('Choose at least one audio file.');
    }
    if (count($files) > 20) {
        throw new RuntimeException('You can upload a maximum of 20 files at a time.');
    }

    $artist = trim((string) ($metadata['artist'] ?? ''));
    $genre = trim((string) ($metadata['genre'] ?? ''));
    $album = trim((string) ($metadata['album'] ?? ''));
    $rights = !empty($metadata['rights_confirmed']) ? 1 : 0;
    if ($artist === '' || mb_strlen($artist) > 180 || mb_strlen($genre) > 100 || mb_strlen($album) > 180) {
        throw new RuntimeException('Enter a valid artist name, genre and album.');
    }
    if (!$rights) {
        throw new RuntimeException('Confirm that you own or are authorized to submit these recordings.');
    }

    $root = dirname(__DIR__);
    $relativeDir = 'uploads/music/' . date('Y') . '/' . date('m');
    $absoluteDir = $root . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0750, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('The music upload directory could not be created.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $savedPaths = [];
    $inserted = 0;
    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare(
            'INSERT INTO tracks
             (partner_id, title, artist, genre, album, file_path, duration, status, source, submitted_by, rights_confirmed, reviewed_by, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($files as $index => $file) {
            $extension = music_validate_upload($file);
            $title = trim((string) ($metadata['title'] ?? ''));
            if (count($files) > 1 || $title === '') {
                $title = pathinfo($file['name'], PATHINFO_FILENAME);
                $title = preg_replace('/[_-]+/', ' ', $title) ?? $title;
                $title = trim($title);
            }
            if ($title === '' || mb_strlen($title) > 180) {
                throw new RuntimeException('Track title must be between 1 and 180 characters.');
            }

            $storedName = bin2hex(random_bytes(18)) . '.' . $extension;
            $absolutePath = $absoluteDir . '/' . $storedName;
            if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                throw new RuntimeException('Could not store ' . e($file['name']) . '.');
            }
            $savedPaths[] = $absolutePath;
            $webPath = $relativeDir . '/' . $storedName;

            $insert->execute([
                $partnerId,
                $title,
                $artist,
                $genre !== '' ? $genre : null,
                $album !== '' ? $album : null,
                $webPath,
                $status,
                $source,
                (int) $actor['id'],
                $rights,
                ($source === 'admin' && $status === 'active') ? (int) $actor['id'] : null,
                ($source === 'admin' && $status === 'active') ? date('Y-m-d H:i:s') : null
            ]);
            $inserted++;
        }
        $pdo->commit();
        return $inserted;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($savedPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        throw $exception;
    }
}
