<?php
$albumUrl = isset($_REQUEST['url']) ? trim((string) $_REQUEST['url']) : '';
$style = (isset($_REQUEST['style']) && $_REQUEST['style'] === 'ubb') ? 'ubb' : 'html';
$br = isset($_REQUEST['br']);
$lf = isset($_REQUEST['lf']) ? (int) $_REQUEST['lf'] : 1;
$size = isset($_REQUEST['size']) ? (int) $_REQUEST['size'] : 1024;
if ($size < 0) {
    $size = 0;
}
if ($size > 4096) {
    $size = 4096;
}

$error = '';
$title = '';
$photos = [];

if ($albumUrl !== '') {
    try {
        [$title, $photos] = fetch_google_photos_album($albumUrl);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$wantJson = isset($_REQUEST['format']) && $_REQUEST['format'] === 'json';
if ($wantJson) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    if ($albumUrl === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing url parameter.'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($error !== '') {
        http_response_code(400);
        echo json_encode(['error' => $error], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $out = [];
    foreach ($photos as $photo) {
        $out[] = [
            'id' => $photo['id'],
            'url' => sized_photo_url($photo['url'], $size),
            'width' => $photo['width'],
            'height' => $photo['height'],
        ];
    }
    echo json_encode([
        'title' => $title,
        'photos' => $out,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Google Photos dump</title>
<link rel="stylesheet" href="style.css">
</head>
<body<?php echo ($photos || $error !== '' || $albumUrl !== '') ? ' class="has-result"' : ''; ?>>
<main>
  <h1>Google Photos dump</h1>
  <p class="hint">Paste a share link to get <code>&lt;img&gt;</code> or <code>[img]</code> markup for every photo.</p>
  <form action="" method="get">
    <div class="url-row">
      <input type="url" name="url" required
        placeholder="https://photos.app.goo.gl/n7KqP3wLm9XsT2bY4"
        value="<?php echo h($albumUrl); ?>"
        aria-label="Share URL" autofocus>
      <button type="submit">Dump</button>
    </div>
    <label class="field">Image width (0 = original)
      <input type="number" name="size" min="0" max="4096" value="<?php echo (int) $size; ?>">
    </label>
    <div class="opts">
      <label><input type="radio" name="style" value="html"<?php echo $style === 'html' ? ' checked' : ''; ?>> &lt;img src=""&gt;</label>
      <label><input type="radio" name="style" value="ubb"<?php echo $style === 'ubb' ? ' checked' : ''; ?>> [img][/img]</label>
      <label><input type="checkbox" name="br" value="1"<?php echo $br ? ' checked' : ''; ?>> append &lt;br&gt;</label>
      <label><input type="checkbox" name="lf" value="1"<?php echo $lf ? ' checked' : ''; ?>> one tag per line</label>
    </div>
  </form>
<?php
if ($error !== '') {
    echo '  <p class="error">' . h($error) . '</p>' . "\n";
} elseif ($photos) {
    $lines = [];
    foreach ($photos as $photo) {
        $src = sized_photo_url($photo['url'], $size);
        if ($style === 'ubb') {
            $line = '[img]' . $src . '[/img]';
        } else {
            $line = '<img src="' . $src . '">';
        }
        if ($br) {
            $line .= '<br>';
        }
        $lines[] = $line;
    }
    $markup = implode($lf ? "\n" : '', $lines);
    $heading = $title !== '' ? $title : 'Album';
    echo '  <div id="result">' . "\n";
    echo '    <h2>' . h($heading) . ' (' . count($photos) . ')</h2>' . "\n";
    echo '    <p class="hint">Copy the markup below. URLs stay valid while the album remains shared.</p>' . "\n";
    echo '    <textarea readonly id="markup" wrap="off">' . h($markup) . '</textarea>' . "\n";
    echo '    <div class="preview">' . "\n";
    $shown = 0;
    foreach ($photos as $photo) {
        if ($shown >= 24) {
            break;
        }
        $src = sized_photo_url($photo['url'], 160);
        echo '      <img src="' . h($src) . '" alt="">' . "\n";
        $shown++;
    }
    echo '    </div>' . "\n";
    echo '  </div>' . "\n";
} elseif ($albumUrl !== '') {
    echo '  <p class="error">No photos found. The album must be shared via link.</p>' . "\n";
}
?>
  <p class="nav"><a href="../">projects</a></p>
</main>
</body>
</html>
<?php
/**
 * Escape text for HTML.
 */
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Fetch photo URLs from a public Google Photos share link.
 *
 * @return array{0:string,1:list<array{id:string,url:string,width:int,height:int}>}
 */
function fetch_google_photos_album(string $url): array
{
    if (!is_google_photos_share_url($url)) {
        throw new RuntimeException('URL must be a Google Photos share link (photos.app.goo.gl or photos.google.com/share/...).');
    }

    $html = http_get_google($url);
    [$albumId, $key] = extract_album_id_and_key($html, $url);

    try {
        [$title, $photos] = fetch_album_via_rpc($albumId, $key);
    } catch (Throwable $e) {
        $photos = [];
        $title = '';
        $rpcError = $e->getMessage();
    }

    if (!$photos) {
        [$title, $photos] = extract_album_from_html($html, $title);
    }

    if (!$photos && isset($rpcError)) {
        throw new RuntimeException($rpcError);
    }

    return [$title, $photos];
}

function is_google_photos_share_url(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
        return false;
    }
    $host = strtolower($parts['host']);
    return in_array($host, ['photos.app.goo.gl', 'photos.google.com', 'www.photos.google.com'], true);
}

function extract_album_id_and_key(string $html, string $inputUrl): array
{
    $candidates = [];
    if (preg_match('/<link\s+rel="canonical"\s+href="([^"]+)"/i', $html, $m)) {
        $candidates[] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    $candidates[] = $inputUrl;

    foreach ($candidates as $candidate) {
        $parsed = parse_share_ids_from_url($candidate);
        if ($parsed !== null) {
            return $parsed;
        }
    }

    if (preg_match('#/share/([^/?\'"&]+)#', $html, $m)
        && preg_match('/[?&]key=([A-Za-z0-9_-]+)/', $html, $km)
    ) {
        return [$m[1], $km[1]];
    }

    throw new RuntimeException('Could not find album id and key. Use a share link, not a private library URL.');
}

function parse_share_ids_from_url(string $url): ?array
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['path'])) {
        return null;
    }
    if (!preg_match('#/share/([^/]+)#', $parts['path'], $m)) {
        return null;
    }
    $albumId = $m[1];
    $key = null;
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
        $key = isset($query['key']) ? (string) $query['key'] : null;
    }
    if ($albumId === '' || $key === null || $key === '') {
        return null;
    }
    return [$albumId, $key];
}

/**
 * @return array{0:string,1:list<array{id:string,url:string,width:int,height:int}>}
 */
function fetch_album_via_rpc(string $albumId, string $key): array
{
    $photos = [];
    $title = '';
    $token = null;

    for ($page = 0; $page < 50; $page++) {
        $inner = json_encode([$albumId, $token, null, $key], JSON_UNESCAPED_SLASHES);
        $freq = json_encode([[['snAcKc', $inner]]], JSON_UNESCAPED_SLASHES);
        $raw = http_post_google(
            'https://photos.google.com/_/PhotosUi/data/batchexecute',
            http_build_query(['f.req' => $freq], '', '&', PHP_QUERY_RFC3986)
        );
        $raw = preg_replace("/^\)\]\}'\s*/", '', $raw) ?? $raw;
        $rows = json_decode($raw, true);
        if (!is_array($rows)) {
            throw new RuntimeException('Google Photos returned an unreadable album listing.');
        }

        $payloadJson = null;
        foreach ($rows as $row) {
            if (is_array($row) && ($row[1] ?? null) === 'snAcKc' && isset($row[2])) {
                $payloadJson = $row[2];
                break;
            }
        }
        if (!is_string($payloadJson) || $payloadJson === '') {
            throw new RuntimeException('Google Photos did not return album contents. Is the album still shared?');
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload)) {
            throw new RuntimeException('Google Photos album payload was invalid.');
        }

        if ($title === '' && isset($payload[3][1]) && is_string($payload[3][1])) {
            $title = $payload[3][1];
        }

        $items = $payload[1] ?? [];
        if (is_array($items)) {
            foreach ($items as $item) {
                $photo = photo_from_item($item);
                if ($photo !== null) {
                    $photos[] = $photo;
                }
            }
        }

        $token = $payload[2] ?? null;
        if (!is_string($token) || $token === '') {
            break;
        }
        if (count($photos) >= 2000) {
            break;
        }
    }

    return [$title, $photos];
}

/**
 * @return array{0:string,1:list<array{id:string,url:string,width:int,height:int}>}
 */
function extract_album_from_html(string $html, string $title): array
{
    $photos = [];
    if (!preg_match_all(
        '/AF_initDataCallback\(\{[\s\S]*?data:(\[[\s\S]*?\]),\s*sideChannel:[\s\S]*?\}\);<\/script>/',
        $html,
        $matches
    )) {
        return [$title, $photos];
    }

    foreach ($matches[1] as $blob) {
        $data = json_decode($blob, true);
        if (!is_array($data) || empty($data[1]) || !is_array($data[1])) {
            continue;
        }
        $first = $data[1][0] ?? null;
        $probe = photo_from_item($first);
        if ($probe === null) {
            continue;
        }
        foreach ($data[1] as $item) {
            $photo = photo_from_item($item);
            if ($photo !== null) {
                $photos[] = $photo;
            }
        }
        if ($title === '' && isset($data[3][1]) && is_string($data[3][1])) {
            $title = $data[3][1];
        }
        if ($photos) {
            break;
        }
    }

    return [$title, $photos];
}

function photo_from_item(mixed $item): ?array
{
    if (!is_array($item) || empty($item[0]) || !is_string($item[0]) || empty($item[1]) || !is_array($item[1])) {
        return null;
    }
    $url = $item[1][0] ?? null;
    if (!is_string($url) || !preg_match('#^https://lh3\.googleusercontent\.com/#', $url)) {
        return null;
    }
    return [
        'id' => $item[0],
        'url' => $url,
        'width' => isset($item[1][1]) ? (int) $item[1][1] : 0,
        'height' => isset($item[1][2]) ? (int) $item[1][2] : 0,
    ];
}

function sized_photo_url(string $url, int $size): string
{
    $url = preg_replace('/=[^=]*$/', '', $url) ?? $url;
    if ($size > 0) {
        return $url . '=w' . $size;
    }
    return $url;
}

function http_get_google(string $url): string
{
    $current = $url;
    for ($i = 0; $i < 8; $i++) {
        if (!is_google_photos_share_url($current)) {
            throw new RuntimeException('Refusing redirect away from Google Photos.');
        }
        [$status, $body, $headers] = http_request('GET', $current);
        if ($status >= 300 && $status < 400) {
            $location = header_value($headers, 'Location');
            if ($location === null) {
                throw new RuntimeException('Google Photos redirect was missing a Location header.');
            }
            $current = resolve_url($current, $location);
            continue;
        }
        if ($status === 404) {
            throw new RuntimeException('Album not found (404). Check that the share link still works.');
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("Google Photos returned HTTP $status.");
        }
        return $body;
    }
    throw new RuntimeException('Too many redirects following the share link.');
}

function http_post_google(string $url, string $body): string
{
    [$status, $response] = http_request('POST', $url, $body, [
        'Content-Type: application/x-www-form-urlencoded;charset=UTF-8',
        'Origin: https://photos.google.com',
        'Referer: https://photos.google.com/',
    ]);
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("Google Photos listing failed (HTTP $status).");
    }
    return $response;
}

/**
 * @param list<string> $extraHeaders
 * @return array{0:int,1:string,2:list<string>}
 */
function http_request(string $method, string $url, ?string $body = null, array $extraHeaders = []): array
{
    $headers = array_merge([
        'User-Agent: Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
        'Accept: text/html,application/json,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
    ], $extraHeaders);

    $http = [
        'method' => $method,
        'follow_location' => 0,
        'timeout' => 25,
        'header' => implode("\r\n", $headers),
        'ignore_errors' => true,
    ];
    if ($body !== null) {
        $http['content'] = $body;
    }

    $ctx = stream_context_create(['http' => $http]);
    $response = @file_get_contents($url, false, $ctx);
    if ($response === false) {
        throw new RuntimeException('Failed to contact Google Photos.');
    }

    $status = 0;
    $responseHeaders = $http_response_header ?? [];
    foreach ($responseHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    return [$status, $response, $responseHeaders];
}

function header_value(array $headers, string $name): ?string
{
    $prefix = strtolower($name) . ':';
    foreach ($headers as $line) {
        if (stripos($line, $prefix) === 0) {
            return trim(substr($line, strlen($prefix)));
        }
    }
    return null;
}

function resolve_url(string $base, string $location): string
{
    if (preg_match('#^https?://#i', $location)) {
        return $location;
    }
    $parts = parse_url($base);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $location;
    }
    $scheme = $parts['scheme'];
    $host = $parts['host'];
    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
    if (str_starts_with($location, '/')) {
        return $scheme . '://' . $host . $port . $location;
    }
    $dir = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');
    return $scheme . '://' . $host . $port . $dir . $location;
}
