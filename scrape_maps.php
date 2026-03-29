<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\Exception\Internal\WebDriverCurlException;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Facebook\WebDriver\WebDriverWait;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function parseArguments(array $argv): array
{
    $options = getopt('', ['query:', 'output::', 'json::', 'xlsx::', 'txt::', 'out-dir::', 'selenium-url::', 'max::', 'headless::']);

    $query = isset($options['query']) ? trim((string) $options['query']) : '';
    if ($query === '') {
        fwrite(STDOUT, "Masukkan query: ");
        $input = fgets(STDIN);
        $query = is_string($input) ? trim($input) : '';
    }

    if ($query === '') {
        fwrite(STDERR, "Error: query tidak boleh kosong.\n");
        exit(1);
    }

    $safeBase = preg_replace('/[^a-z0-9]+/i', '_', strtolower($query));
    $safeBase = trim((string) $safeBase, '_');
    if ($safeBase === '') {
        $safeBase = 'maps_result';
    }

    $outDir = isset($options['out-dir']) ? trim((string) $options['out-dir']) : 'outputs';
    if ($outDir === '') {
        $outDir = 'outputs';
    }

    $csvName = isset($options['output']) ? (string) $options['output'] : $safeBase . '.csv';
    $jsonName = isset($options['json']) ? (string) $options['json'] : $safeBase . '.json';
    $xlsxName = isset($options['xlsx']) ? (string) $options['xlsx'] : $safeBase . '.xlsx';
    $txtName = isset($options['txt']) ? (string) $options['txt'] : $safeBase . '.txt';

    $csvOutput = buildOutputPath($outDir, $csvName);
    $jsonOutput = buildOutputPath($outDir, $jsonName);
    $xlsxOutput = buildOutputPath($outDir, $xlsxName);
    $txtOutput = buildOutputPath($outDir, $txtName);
    $seleniumUrl = isset($options['selenium-url']) ? trim((string) $options['selenium-url']) : '';
    $max = isset($options['max']) ? max(0, (int) $options['max']) : 0;

    $headlessRaw = isset($options['headless']) ? strtolower((string) $options['headless']) : '1';
    $headless = !in_array($headlessRaw, ['0', 'false', 'no'], true);

    return [
        'query' => $query,
        'csv_output' => $csvOutput,
        'json_output' => $jsonOutput,
        'xlsx_output' => $xlsxOutput,
        'txt_output' => $txtOutput,
        'out_dir' => $outDir,
        'selenium_url' => $seleniumUrl,
        'max' => $max,
        'headless' => $headless,
    ];
}

function buildOutputPath(string $outDir, string $nameOrPath): string
{
    if ($nameOrPath === '') {
        return rtrim($outDir, '/') . '/output.txt';
    }

    if (str_starts_with($nameOrPath, '/')) {
        return $nameOrPath;
    }

    if (str_contains($nameOrPath, '/')) {
        return $nameOrPath;
    }

    return rtrim($outDir, '/') . '/' . $nameOrPath;
}

function ensureParentDirectory(string $path): void
{
    $dir = dirname($path);
    if ($dir === '' || $dir === '.') {
        return;
    }

    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException("Gagal membuat folder output: {$dir}");
    }
}

function buildMapsSearchUrl(string $query): string
{
    $params = http_build_query([
        'api' => '1',
        'query' => $query,
        'hl' => 'id',
    ]);

    return 'https://www.google.com/maps/search/?' . $params;
}

function createDriver(string $seleniumUrl, bool $headless): RemoteWebDriver
{
    $options = new ChromeOptions();
    $args = [
        '--disable-gpu',
        '--window-size=1366,2000',
        '--lang=id-ID',
        '--no-sandbox',
        '--disable-dev-shm-usage',
    ];

    if ($headless) {
        $args[] = '--headless=new';
    }

    $options->addArguments($args);

    $capabilities = DesiredCapabilities::chrome();
    $capabilities->setCapability(ChromeOptions::CAPABILITY_W3C, $options);

    $candidates = [];
    if ($seleniumUrl !== '') {
        $candidates[] = $seleniumUrl;
    } else {
        $candidates = [
            'http://127.0.0.1:9515',
            'http://localhost:9515',
            'http://localhost:4444/wd/hub',
        ];
    }

    $errors = [];
    foreach ($candidates as $candidate) {
        try {
            echo "Mencoba koneksi WebDriver: {$candidate}\n";
            return RemoteWebDriver::create($candidate, $capabilities, 120000, 120000);
        } catch (WebDriverCurlException $e) {
            $errors[] = "{$candidate} => {$e->getMessage()}";
        }
    }

    throw new RuntimeException(
        "Tidak bisa terhubung ke WebDriver. " .
        "Jalankan Chromedriver lokal: `chromedriver --port=9515`, " .
        "atau Selenium Server. " .
        "Kamu juga bisa set endpoint manual via --selenium-url.\n" .
        "Detail percobaan: " . implode(' | ', $errors)
    );
}

function waitForFeed(RemoteWebDriver $driver, int $timeout = 30)
{
    $wait = new WebDriverWait($driver, $timeout);

    try {
        return $wait->until(
            WebDriverExpectedCondition::presenceOfElementLocated(
                WebDriverBy::cssSelector('div[role="feed"]')
            )
        );
    } catch (TimeoutException $e) {
        $title = trim((string) $driver->getTitle());
        $currentUrl = trim((string) $driver->getCurrentURL());

        $isDetailPage = false;
        try {
            $h1 = $driver->findElement(WebDriverBy::cssSelector('h1.DUwDvf'));
            $isDetailPage = trim((string) $h1->getText()) !== '';
        } catch (NoSuchElementException $ignored) {
            $isDetailPage = false;
        }

        if ($isDetailPage) {
            throw new RuntimeException(
                "Google Maps membuka halaman detail tempat (bukan list hasil), " .
                "jadi panel infinite scroll tidak ada. " .
                "Coba ubah query agar lebih umum.\n" .
                "Title: {$title}\nURL: {$currentUrl}"
            );
        }

        throw new RuntimeException(
            "Panel list hasil (infinite scroll) tidak ditemukan.\n" .
            "Kemungkinan halaman belum termuat penuh, ada halaman verifikasi/consent, " .
            "atau query tidak menghasilkan list.\n" .
            "Title: {$title}\nURL: {$currentUrl}",
            0,
            $e
        );
    }
}

function formatThrowable(Throwable $e): string
{
    $message = trim($e->getMessage());
    if ($message !== '') {
        return $message;
    }

    return get_class($e);
}

function collectPlaceLinks(RemoteWebDriver $driver, int $max = 0): array
{
    $feed = waitForFeed($driver);

    $sameCountCycles = 0;
    $previousCount = 0;
    $seenLinks = [];

    while (true) {
        $cards = $driver->findElements(WebDriverBy::cssSelector('div[role="article"] a[href*="/maps/place/"]'));

        foreach ($cards as $anchor) {
            $href = $anchor->getAttribute('href');
            if (is_string($href) && $href !== '') {
                $seenLinks[$href] = true;
            }
        }

        $currentCount = count($seenLinks);
        echo "[Scroll] total kandidat tempat: {$currentCount}\n";

        if ($max > 0 && $currentCount >= $max) {
            break;
        }

        if ($currentCount === $previousCount) {
            $sameCountCycles++;
        } else {
            $sameCountCycles = 0;
            $previousCount = $currentCount;
        }

        if ($sameCountCycles >= 6) {
            break;
        }

        $driver->executeScript('arguments[0].scrollTop = arguments[0].scrollHeight;', [$feed]);
        usleep(1200000);
    }

    $links = array_keys($seenLinks);
    sort($links);

    if ($max > 0) {
        $links = array_slice($links, 0, $max);
    }

    return $links;
}

function safeGetText(RemoteWebDriver $driver, array $selectors): string
{
    foreach ($selectors as $selector) {
        try {
            $element = $driver->findElement(WebDriverBy::cssSelector($selector));
            $text = trim((string) $element->getText());
            if ($text !== '') {
                return $text;
            }
        } catch (NoSuchElementException $e) {
            continue;
        }
    }

    return '';
}

function safeGetHref(RemoteWebDriver $driver, array $selectors): string
{
    foreach ($selectors as $selector) {
        try {
            $element = $driver->findElement(WebDriverBy::cssSelector($selector));
            $href = trim((string) $element->getAttribute('href'));
            if ($href !== '') {
                return $href;
            }
        } catch (NoSuchElementException $e) {
            continue;
        }
    }

    return '';
}

function parseRatingAndReviewCount(string $text): array
{
    $normalized = trim($text);
    if ($normalized === '') {
        return ['', ''];
    }

    $rating = '';
    if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/', $normalized, $m)) {
        $rating = str_replace(',', '.', $m[1]);
    }

    $reviewCount = '';
    if (preg_match('/\(([\d.,]+)\)/', $normalized, $m)) {
        $reviewCount = preg_replace('/\D+/', '', $m[1]) ?? '';
    } elseif (preg_match('/([\d.,]+)\s*(?:ulasan|reviews?)/i', $normalized, $m)) {
        $reviewCount = preg_replace('/\D+/', '', $m[1]) ?? '';
    }

    return [$rating, $reviewCount];
}

function extractRatingAndReviewCount(RemoteWebDriver $driver): array
{
    $candidates = [];

    foreach ([
        'button[jsaction*="pane.rating.moreReviews"]',
        'div.F7nice',
        'div[role="main"] [aria-label*="ulasan"]',
        'div[role="main"] [aria-label*="reviews"]',
    ] as $selector) {
        try {
            $element = $driver->findElement(WebDriverBy::cssSelector($selector));
            $txt = trim((string) $element->getText());
            if ($txt !== '') {
                $candidates[] = $txt;
            }
            $aria = trim((string) $element->getAttribute('aria-label'));
            if ($aria !== '') {
                $candidates[] = $aria;
            }
        } catch (NoSuchElementException $e) {
            continue;
        }
    }

    foreach ($candidates as $candidate) {
        [$rating, $reviewCount] = parseRatingAndReviewCount($candidate);
        if ($rating !== '' || $reviewCount !== '') {
            return [$rating, $reviewCount];
        }
    }

    return ['', ''];
}

function scrapePlace(RemoteWebDriver $driver, string $url): array
{
    $driver->get($url);

    $wait = new WebDriverWait($driver, 20);
    $wait->until(
        WebDriverExpectedCondition::presenceOfElementLocated(
            WebDriverBy::cssSelector('h1')
        )
    );

    usleep(600000);

    $name = safeGetText($driver, [
        'h1.DUwDvf',
        'h1',
    ]);

    $address = safeGetText($driver, [
        'button[data-item-id="address"] .Io6YTe',
        'button[data-item-id="address"]',
    ]);

    $phone = safeGetText($driver, [
        'button[data-item-id^="phone"] .Io6YTe',
        'button[data-tooltip*="telepon"] .Io6YTe',
        'button[data-tooltip*="phone"] .Io6YTe',
        'button[data-item-id^="phone"]',
    ]);

    $website = safeGetHref($driver, [
        'a[data-item-id="authority"]',
        'a[data-item-id="menu"]',
    ]);
    [$rating, $reviewCount] = extractRatingAndReviewCount($driver);

    return [
        'name' => $name,
        'phone' => $phone,
        'address' => $address,
        'website' => $website,
        'maps_url' => $url,
        'rating' => $rating,
        'review_count' => $reviewCount,
    ];
}

function saveCsv(string $path, array $rows): void
{
    ensureParentDirectory($path);

    $fp = fopen($path, 'wb');
    if ($fp === false) {
        throw new RuntimeException("Gagal membuat file CSV: {$path}");
    }

    fputcsv($fp, ['name', 'phone', 'address', 'website', 'maps_url']);

    foreach ($rows as $row) {
        fputcsv($fp, [
            $row['name'] ?? '',
            $row['phone'] ?? '',
            $row['address'] ?? '',
            $row['website'] ?? '',
            $row['maps_url'] ?? '',
        ]);
    }

    fclose($fp);
}

function saveJson(string $path, array $rows): void
{
    ensureParentDirectory($path);

    $orderedRows = [];
    foreach ($rows as $row) {
        $orderedRows[] = [
            'name' => $row['name'] ?? '',
            'phone' => $row['phone'] ?? '',
            'address' => $row['address'] ?? '',
            'website' => $row['website'] ?? '',
            'maps_url' => $row['maps_url'] ?? '',
        ];
    }

    $json = json_encode($orderedRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Gagal encode JSON.');
    }

    file_put_contents($path, $json);
}

function saveXlsx(string $path, array $rows): void
{
    ensureParentDirectory($path);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Maps Data');

    $headers = ['name', 'phone', 'address', 'website', 'maps_url', 'rating', 'review_count'];
    $sheet->fromArray($headers, null, 'A1');

    $line = 2;
    foreach ($rows as $row) {
        $sheet->fromArray([
            $row['name'] ?? '',
            $row['phone'] ?? '',
            $row['address'] ?? '',
            $row['website'] ?? '',
            $row['maps_url'] ?? '',
            $row['rating'] ?? '',
            $row['review_count'] ?? '',
        ], null, 'A' . $line);
        $line++;
    }

    $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
    for ($i = 1; $i <= count($headers); $i++) {
        $column = Coordinate::stringFromColumnIndex($i);
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
    $sheet->setAutoFilter("A1:{$lastColumn}1");

    $writer = new Xlsx($spreadsheet);
    $writer->save($path);
}

function normalizePhone(string $phone): string
{
    return preg_replace('/\D+/', '', $phone) ?? '';
}

function saveTxt(string $path, string $query, array $rows): void
{
    ensureParentDirectory($path);

    $lines = [];
    $no = 1;
    $lines[] = trim($query) . ':';

    foreach ($rows as $row) {
        $name = trim((string) ($row['name'] ?? ''));
        $phone = normalizePhone((string) ($row['phone'] ?? ''));

        if ($name === '' || $phone === '') {
            continue;
        }

        $lines[] = $no . '. ' . $name . ' - ' . $phone;
        $no++;
    }

    $content = implode(PHP_EOL, $lines);
    if ($content !== '') {
        $content .= PHP_EOL;
    }

    file_put_contents($path, $content);
}

function main(array $argv): void
{
    $config = parseArguments($argv);

    $driver = null;

    try {
        $driver = createDriver($config['selenium_url'], $config['headless']);

        $queryUrl = buildMapsSearchUrl($config['query']);
        echo "Membuka: {$queryUrl}\n";
        $driver->get($queryUrl);

        usleep(2000000);

        $currentUrl = (string) $driver->getCurrentURL();
        if (str_contains($currentUrl, '/maps/dir/')) {
            echo "Terdeteksi redirect ke mode rute, mencoba paksa kembali ke mode pencarian list...\n";
            $driver->get($queryUrl);
            usleep(2000000);
        }

        $links = collectPlaceLinks($driver, $config['max']);
        echo "Total link tempat ditemukan: " . count($links) . "\n";

        $results = [];
        $index = 0;
        $total = count($links);

        foreach ($links as $link) {
            $index++;
            echo "[{$index}/{$total}] Scrape detail: {$link}\n";
            try {
                $results[] = scrapePlace($driver, $link);
            } catch (Throwable $e) {
                echo "  Gagal scrape link ini: " . $e->getMessage() . "\n";
            }
        }

        saveCsv($config['csv_output'], $results);
        saveJson($config['json_output'], $results);
        saveXlsx($config['xlsx_output'], $results);
        saveTxt($config['txt_output'], $config['query'], $results);

        echo "\nSelesai.\n";
        echo "CSV : {$config['csv_output']}\n";
        echo "JSON: {$config['json_output']}\n";
        echo "XLSX: {$config['xlsx_output']}\n";
        echo "TXT : {$config['txt_output']}\n";
        echo "Total data: " . count($results) . "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "ERROR: " . formatThrowable($e) . "\n");
        exit(1);
    } finally {
        if ($driver instanceof RemoteWebDriver) {
            $driver->quit();
        }
    }
}

main($argv);
