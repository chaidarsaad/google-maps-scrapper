#!/usr/bin/env bash
set -euo pipefail

if ! command -v google-chrome >/dev/null 2>&1; then
  echo "ERROR: google-chrome tidak ditemukan di PATH."
  echo "Pastikan Google Chrome sudah terinstall."
  exit 1
fi

if ! command -v curl >/dev/null 2>&1; then
  echo "ERROR: curl belum terinstall."
  echo "Install dulu: sudo apt install -y curl"
  exit 1
fi

if ! command -v unzip >/dev/null 2>&1; then
  echo "ERROR: unzip belum terinstall."
  echo "Install dulu: sudo apt install -y unzip"
  exit 1
fi

if ! command -v php >/dev/null 2>&1; then
  echo "ERROR: php belum terinstall (dibutuhkan untuk parse JSON)."
  exit 1
fi

CHROME_VERSION="$(google-chrome --version | awk '{print $3}')"
if [[ -z "${CHROME_VERSION}" ]]; then
  echo "ERROR: gagal membaca versi Google Chrome."
  exit 1
fi

CHROME_MAJOR="${CHROME_VERSION%%.*}"
echo "Chrome version : ${CHROME_VERSION}"
echo "Chrome major   : ${CHROME_MAJOR}"

JSON_URL="https://googlechromelabs.github.io/chrome-for-testing/latest-versions-per-milestone-with-downloads.json"
TMP_JSON="$(mktemp)"
TMP_DIR="$(mktemp -d)"

cleanup() {
  rm -f "${TMP_JSON}"
  rm -rf "${TMP_DIR}"
}
trap cleanup EXIT

echo "Mengambil metadata resmi Chrome for Testing..."
curl -fsSL "${JSON_URL}" -o "${TMP_JSON}"

readarray -t RESOLVED < <(php -r '
$jsonPath = $argv[1];
$major = $argv[2];
$raw = file_get_contents($jsonPath);
if ($raw === false) {
    fwrite(STDERR, "Gagal membaca file JSON.\n");
    exit(1);
}
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data["milestones"][$major])) {
    fwrite(STDERR, "Milestone Chrome tidak ditemukan di metadata: " . $major . "\n");
    exit(2);
}
$m = $data["milestones"][$major];
if (!isset($m["version"])) {
    fwrite(STDERR, "Versi milestone tidak tersedia.\n");
    exit(3);
}
$driverUrl = null;
if (isset($m["downloads"]["chromedriver"]) && is_array($m["downloads"]["chromedriver"])) {
    foreach ($m["downloads"]["chromedriver"] as $item) {
        if (($item["platform"] ?? "") === "linux64") {
            $driverUrl = $item["url"] ?? null;
            break;
        }
    }
}
if (!$driverUrl) {
    fwrite(STDERR, "URL chromedriver linux64 tidak ditemukan.\n");
    exit(4);
}
echo $m["version"], PHP_EOL;
echo $driverUrl, PHP_EOL;
' "${TMP_JSON}" "${CHROME_MAJOR}")

if [[ "${#RESOLVED[@]}" -lt 2 ]]; then
  echo "ERROR: gagal resolve versi/URL ChromeDriver."
  exit 1
fi

DRIVER_VERSION="${RESOLVED[0]}"
DRIVER_URL="${RESOLVED[1]}"

echo "Driver version : ${DRIVER_VERSION}"
echo "Driver URL     : ${DRIVER_URL}"

ZIP_PATH="${TMP_DIR}/chromedriver-linux64.zip"
echo "Download chromedriver..."
curl -fL "${DRIVER_URL}" -o "${ZIP_PATH}"

echo "Extract file..."
unzip -q -o "${ZIP_PATH}" -d "${TMP_DIR}"

BIN_PATH="$(find "${TMP_DIR}" -type f -name chromedriver | head -n 1)"
if [[ -z "${BIN_PATH}" ]]; then
  echo "ERROR: binary chromedriver tidak ditemukan setelah extract."
  exit 1
fi

echo "Install ke /usr/local/bin/chromedriver (butuh sudo)..."
sudo install -m 0755 "${BIN_PATH}" /usr/local/bin/chromedriver

echo "Verifikasi:"
chromedriver --version || true

cat <<'EOF'

Selesai.
Langkah berikutnya:
1) Jalankan driver di terminal terpisah:
   chromedriver --port=9515
2) Jalankan scraper:
   php scrape_maps.php --query="toko kue di kabupaten malang" --selenium-url=http://127.0.0.1:9515

EOF
