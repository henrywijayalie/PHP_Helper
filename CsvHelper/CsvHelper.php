<?php
declare(strict_types=1);

/** Native CSV import/export, no side effects on include. */
final class CsvHelper
{
    private static function dialect(string $delimiter): void
    {
        if (!in_array($delimiter,[',',';','|',"\t"],true)) {
            throw new InvalidArgumentException('Unsupported CSV delimiter.');
        }
    }

    private static function columns(array $columns): void
    {
        if ($columns===[]) throw new InvalidArgumentException('Explicit column mapping required.');
        $seen=[];
        foreach ($columns as $key=>$label) {
            if ((!is_string($key) && !is_int($key)) || !is_string($label) || $label==='' || isset($seen[$label])) {
                throw new InvalidArgumentException('Columns require unique nonempty header labels.');
            }
            $seen[$label]=true;
        }
    }

    private static function cell(mixed $value,bool $spreadsheetSafe): string
    {
        if ($value===null) return '';
        if (is_bool($value)) return $value?'1':'0';
        if (!is_string($value) && !is_int($value) && !is_float($value)) throw new InvalidArgumentException('CSV cells must be scalar or null.');
        if (is_float($value) && !is_finite($value)) throw new InvalidArgumentException('Non-finite CSV number.');
        $s=(string)$value;
        if (!preg_match('//u',$s) || str_contains($s,"\0")) throw new InvalidArgumentException('CSV requires valid UTF-8 without NUL.');
        // Spreadsheet mode deliberately changes dangerous text; use raw mode only for trusted machine interchange.
        if ($spreadsheetSafe && is_string($value) && (preg_match('/\A[\x00-\x20\p{Z}\x{FEFF}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u',$s) || preg_match('/\A[\t\r\n]/',$s))) $s="'".$s;
        return $s;
    }

    private static function put($stream,array $cells,string $delimiter): void
    {
        if (fputcsv($stream,$cells,$delimiter,'"','',"\r\n")===false) throw new RuntimeException('CSV write failed.');
    }

    /** Write to a caller-owned writable stream; never close it. Returns number of data records. */
    public static function export($stream, iterable $data, array $columns, string $delimiter=',', bool $header=true, bool $bom=false, bool $spreadsheetSafe=true): int
    {
        self::dialect($delimiter); self::columns($columns);
        if (!is_resource($stream) || get_resource_type($stream)!=='stream') throw new InvalidArgumentException('Writable stream required.');
        if ($bom && fwrite($stream,"\xEF\xBB\xBF")!==3) throw new RuntimeException('CSV BOM write failed.');
        if ($header) self::put($stream,array_map(fn($v)=>self::cell($v,$spreadsheetSafe),array_values($columns)),$delimiter);
        $n=0;
        foreach ($data as $row) {
            if (!is_array($row)) throw new InvalidArgumentException('CSV rows must be arrays.');
            $cells=[];
            foreach ($columns as $key=>$label) {
                if (!array_key_exists($key,$row)) throw new InvalidArgumentException('Missing mapped CSV column.');
                $cells[]=self::cell($row[$key],$spreadsheetSafe);
            }
            self::put($stream,$cells,$delimiter);
            ++$n;
        }
        return $n;
    }

    public static function generate(iterable $data,array $columns,string $delimiter=',',bool $header=true,bool $bom=false,bool $spreadsheetSafe=true): string
    {
        $f=fopen('php://temp','w+b');
        if ($f===false) throw new RuntimeException('Cannot open temporary CSV stream.');
        try {
            self::export($f,$data,$columns,$delimiter,$header,$bom,$spreadsheetSafe);
            rewind($f);
            $s=stream_get_contents($f);
            if ($s===false) throw new RuntimeException('Cannot read generated CSV.');
            return $s;
        } finally { fclose($f); }
    }

    private static function local(string $path): void
    {
        if ($path==='' || str_contains($path,"\0") || str_contains($path,'://') || is_link($path)) throw new InvalidArgumentException('Trusted local file path required.');
    }

    /** Exclusive creation; existing file is never overwritten. Remove incomplete file on error. */
    public static function save(string $path,iterable $data,array $columns,string $delimiter=',',bool $header=true,bool $bom=false,bool $spreadsheetSafe=true): int
    {
        self::local($path); self::dialect($delimiter); self::columns($columns);
        $f=@fopen($path,'xb');
        if ($f===false) throw new RuntimeException('Cannot create CSV file.');
        $ok=false;
        try {
            $n=self::export($f,$data,$columns,$delimiter,$header,$bom,$spreadsheetSafe);
            if (!fflush($f)) throw new RuntimeException('CSV flush failed.');
            $ok=true;
            return $n;
        } finally { fclose($f); if (!$ok) @unlink($path); }
    }

    /** Stage before headers to avoid emitting a half-generated document on validation errors. */
    public static function download(string $filename,iterable $data,array $columns,string $delimiter=',',bool $header=true,bool $bom=true,bool $spreadsheetSafe=true): never
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,119}\.csv\z/i',$filename)) throw new InvalidArgumentException('Invalid CSV filename.');
        if (headers_sent() || ob_get_length()>0) throw new LogicException('Download before output.');
        $f=fopen('php://temp/maxmemory:2097152','w+b');
        if ($f===false) throw new RuntimeException('Cannot stage CSV.');
        try {
            self::export($f,$data,$columns,$delimiter,$header,$bom,$spreadsheetSafe);
            rewind($f);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="'.$filename.'"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            fpassthru($f);
        } finally { fclose($f); }
        exit;
    }

    /** Strict-width UTF-8 records. Optional header becomes associative keys. Blank physical lines are skipped. */
    public static function stream(string $path,string $delimiter=',',bool $header=true): Generator
    {
        self::local($path); self::dialect($delimiter);
        if (!is_file($path) || !is_readable($path)) throw new RuntimeException('CSV file unavailable.');
        $f=@fopen($path,'rb');
        if ($f===false) throw new RuntimeException('Cannot read CSV file.');
        try {
            // Strip BOM before CSV parsing, including when the first header is quoted.
            if (fread($f,3)!=="\xEF\xBB\xBF") rewind($f);
            $keys=null; $width=null;
            while (($row=fgetcsv($f,0,$delimiter,'"',''))!==false) {
                if ($row===[null]) continue;
                foreach ($row as $v) self::cell($v,false);
                if ($width===null) {
                    $width=count($row);
                    if ($header) {
                        if (in_array('',$row,true) || count(array_unique($row,SORT_STRING))!==$width) throw new UnexpectedValueException('Invalid CSV header.');
                        $keys=$row; continue;
                    }
                }
                if (count($row)!==$width) throw new UnexpectedValueException('CSV column count mismatch.');
                yield $header?array_combine($keys,$row):$row;
            }
            if (!feof($f)) throw new RuntimeException('CSV read failed.');
            if ($header && $keys===null) throw new UnexpectedValueException('CSV header missing.');
        } finally { fclose($f); }
    }

    public static function read(string $path,string $delimiter=',',bool $header=true): array
    {
        return iterator_to_array(self::stream($path,$delimiter,$header),false);
    }

    /** Validate parsed structure, not strict RFC quoting grammar or business types. */
    public static function validate(string $path,string $delimiter=',',bool $header=true,?array $expectedColumns=null): array
    {
        self::local($path); self::dialect($delimiter);
        if ($expectedColumns!==null && !$header) throw new InvalidArgumentException('Expected headers require header mode.');
        try {
            if ($expectedColumns!==null) {
                if (!is_file($path) || !is_readable($path)) throw new RuntimeException('CSV file unavailable.');
                $f=@fopen($path,'rb');
                if ($f===false) throw new RuntimeException('Cannot read CSV file.');
                try {
                    if (fread($f,3)!=="\xEF\xBB\xBF") rewind($f);
                    do { $actual=fgetcsv($f,0,$delimiter,'"',''); } while ($actual===[null]);
                    if ($actual!==$expectedColumns) throw new UnexpectedValueException('CSV header mismatch.');
                } finally { fclose($f); }
            }
            $n=0; foreach (self::stream($path,$delimiter,$header) as $_) ++$n;
            return ['valid'=>true,'rows'=>$n,'error'=>null];
        } catch (RuntimeException|InvalidArgumentException $e) {
            return ['valid'=>false,'rows'=>null,'error'=>$e->getMessage()];
        }
    }
}
