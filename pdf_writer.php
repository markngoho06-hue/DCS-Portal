<?php
/**
 * SimplePdf – a tiny, dependency-free PDF writer (plain PHP, no Composer).
 * Enough for the Report of Grades: A4 pages, the standard PDF fonts
 * (Helvetica, Helvetica-Bold, Helvetica-Oblique, Courier), lines and one
 * JPEG image. Coordinates are in points (1/72 in) from the TOP-LEFT corner.
 */
class SimplePdf
{
    public const W = 595.28;   // A4 width  (pt)
    public const H = 841.89;   // A4 height (pt)

    /** Character widths (1/1000 em) for bytes 32..255 in WinAnsi encoding. */
    private const WIDTHS = [
    'helv' => [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,0,222,556,333,1000,556,556,333,1000,667,333,1000,0,611,0,0,222,222,333,333,350,556,1000,333,1000,500,333,944,0,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500],
    'helvb' => [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,0,278,556,500,1000,556,556,333,1000,667,333,1000,0,611,0,0,278,278,500,500,350,556,1000,333,1000,556,333,944,0,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556],
    ];

    /** Font key => [PDF resource name, base font, width table] */
    private const FONTS = [
        'regular' => ['F1', 'Helvetica',         'helv'],
        'bold'    => ['F2', 'Helvetica-Bold',    'helvb'],
        'italic'  => ['F3', 'Helvetica-Oblique', 'helv'],
        'mono'    => ['F4', 'Courier',           null],   // fixed 600
    ];

    private array $pages = [];
    private string $font = 'regular';
    private float $size = 10;
    private ?array $image = null;   // ['data'=>..., 'w'=>, 'h'=>, 'cs'=>]
    private string $title = '';

    public function __construct(string $title = '')
    {
        $this->title = $title;
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    private function out(string $s): void
    {
        $this->pages[count($this->pages) - 1] .= $s . "\n";
    }

    public function setFont(string $font, float $size): void
    {
        $this->font = $font;
        $this->size = $size;
    }

    /** UTF-8 → Windows-1252 (keeps Ñ, é, etc.). */
    private static function enc(string $s): string
    {
        if (function_exists('iconv')) {
            $r = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
            if ($r !== false) return $r;
        }
        return function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $s;
    }

    private static function esc(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    /** Width of a UTF-8 string in points with the current font. */
    public function width(string $s): float
    {
        $bytes = self::enc($s);
        $table = self::FONTS[$this->font][2];
        $w = 0;
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $o = ord($bytes[$i]);
            $w += $table === null ? 600 : (self::WIDTHS[$table][$o - 32] ?? 500);
        }
        return $w * $this->size / 1000;
    }

    /** Draw text with its baseline at (x, y). align: L | C | R (x is the anchor). */
    public function text(float $x, float $y, string $s, string $align = 'L'): void
    {
        if ($s === '') return;
        if ($align === 'C') $x -= $this->width($s) / 2;
        if ($align === 'R') $x -= $this->width($s);
        [$res] = self::FONTS[$this->font];
        $this->out(sprintf('BT /%s %s Tf %s %s Td (%s) Tj ET',
            $res, self::num($this->size), self::num($x), self::num(self::H - $y), self::esc(self::enc($s))));
    }

    /** Split text into lines that fit $maxWidth points. */
    public function wrap(string $s, float $maxWidth): array
    {
        $words = preg_split('/\s+/', trim($s)) ?: [''];
        $lines = [];
        $line = '';
        foreach ($words as $w) {
            $try = $line === '' ? $w : $line . ' ' . $w;
            if ($line !== '' && $this->width($try) > $maxWidth) {
                $lines[] = $line;
                $line = $w;
            } else {
                $line = $try;
            }
        }
        $lines[] = $line;
        return $lines;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6): void
    {
        $this->out(sprintf('%s w %s %s m %s %s l S',
            self::num($width), self::num($x1), self::num(self::H - $y1), self::num($x2), self::num(self::H - $y2)));
    }

    /** Place a JPEG image from a file (only one image per document is needed here). */
    public function jpeg(string $path, float $x, float $y, float $w, float $h): bool
    {
        return is_file($path) && $this->jpegData((string)file_get_contents($path), $x, $y, $w, $h);
    }

    /** Place a JPEG image from raw bytes. Returns false if the data is not a JPEG. */
    public function jpegData(string $data, float $x, float $y, float $w, float $h): bool
    {
        $info = $data !== '' ? @getimagesizefromstring($data) : false;
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return false;
        $this->image = [
            'data' => $data,
            'w'    => $info[0],
            'h'    => $info[1],
            'cs'   => (($info['channels'] ?? 3) === 1) ? 'DeviceGray' : 'DeviceRGB',
        ];
        $this->out(sprintf('q %s 0 0 %s %s %s cm /Im1 Do Q',
            self::num($w), self::num($h), self::num($x), self::num(self::H - $y - $h)));
        return true;
    }

    /** Build the whole PDF file as a string. */
    public function output(): string
    {
        $objects = [];   // index => body (object numbers start at 1)
        $add = function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $add('');   // filled later
        $pagesId   = $add('');

        $fontIds = [];
        foreach (self::FONTS as $key => [$res, $base]) {
            $fontIds[$res] = $add("<< /Type /Font /Subtype /Type1 /BaseFont /$base /Encoding /WinAnsiEncoding >>");
        }
        $fontRes = '';
        foreach ($fontIds as $res => $id) $fontRes .= "/$res $id 0 R ";

        $xobj = '';
        if ($this->image) {
            $im = $this->image;
            $imgId = $add("<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace /{$im['cs']} "
                . "/BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($im['data']) . " >>\nstream\n" . $im['data'] . "\nendstream");
            $xobj = "/XObject << /Im1 $imgId 0 R >>";
        }

        $kids = [];
        foreach ($this->pages as $content) {
            $filter = '';
            if (function_exists('gzcompress')) {
                $content = gzcompress($content);
                $filter = '/Filter /FlateDecode ';
            }
            $cId = $add("<< {$filter}/Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream");
            $kids[] = $add("<< /Type /Page /Parent $pagesId 0 R /MediaBox [0 0 " . self::num(self::W) . ' ' . self::num(self::H) . "] "
                . "/Resources << /Font << $fontRes>> $xobj >> /Contents $cId 0 R >>");
        }

        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages $pagesId 0 R >>";
        $objects[$pagesId - 1]   = '<< /Type /Pages /Kids [' . implode(' ', array_map(fn($k) => "$k 0 R", $kids)) . '] /Count ' . count($kids) . ' >>';
        $infoId = $add('<< /Title (' . self::esc(self::enc($this->title)) . ') /Producer (DCS Student Grade Portal) /CreationDate (D:' . date('YmdHis') . ') >>');

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[$i + 1] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root $catalogId 0 R /Info $infoId 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}