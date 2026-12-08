<?php
declare(strict_types=1);

/** Report-oriented PDF builder. FPDF is loaded only when create() is called. */
final class PdfHelper
{
    private object $pdf;
    private bool $sealed=false;
    private float $margin;
    private ?string $binary=null;

    private function __construct() {}

    public static function create(string $orientation='P',string|array $paper='A4',float $margin=15): self
    {
        if (!in_array($orientation,['P','L'],true) || !is_finite($margin) || $margin<8 || $margin>40) throw new InvalidArgumentException('Invalid PDF layout.');
        if (is_array($paper)) {
            if (!array_is_list($paper) || count($paper)!==2) throw new InvalidArgumentException('Paper must contain width and height in mm.');
            foreach ($paper as $v) if ((!is_float($v)&&!is_int($v)) || !is_finite((float)$v) || $v<100 || $v>1000) throw new InvalidArgumentException('Invalid paper dimension.');
        } elseif (!in_array($paper,['A3','A4','A5','Letter','Legal'],true)) throw new InvalidArgumentException('Unsupported paper.');
        if (!extension_loaded('iconv') || !extension_loaded('zlib')) throw new RuntimeException('PDF requires iconv and zlib.');
        $engine=__DIR__.'/vendor/fpdf/fpdf.php';
        if (defined('FPDF_FONTPATH')) throw new RuntimeException('External FPDF_FONTPATH conflicts with bundled engine.');
        if (class_exists('FPDF',false) && realpath((new ReflectionClass('FPDF'))->getFileName()?:'')!==realpath($engine)) throw new RuntimeException('Another FPDF implementation is already loaded.');
        require_once $engine;
        $obj=new self();
        $obj->margin=$margin;
        $obj->pdf=new class($orientation,'mm',$paper) extends FPDF {
            public string $reportHeader='';
            public string $reportFooter='';
            public string $watermark='';
            public bool $pageNumber=true;
            public string $totalAlias='';
            public function Header() {
                if ($this->watermark!=='') {
                    $this->SetFont('Helvetica','B',25);
                    $this->SetTextColor(225,225,225);
                    $this->SetXY($this->lMargin,$this->GetPageHeight()/2-5);
                    $this->Cell(0,10,$this->watermark,0,0,'C');
                    $this->SetY($this->tMargin);
                }
                if ($this->reportHeader!=='') {
                    $this->SetFont('Helvetica','B',12);
                    $this->SetTextColor(32,45,64);
                    $this->Cell(0,8,$this->reportHeader,0,1,'L');
                    $this->SetDrawColor(180,190,202);
                    $this->Line($this->lMargin,$this->GetY(),$this->GetPageWidth()-$this->rMargin,$this->GetY());
                    $this->Ln(4);
                }
                $this->SetTextColor(0);
            }
            public function Footer() {
                $this->SetY(-12);
                $this->SetFont('Helvetica','',9);
                $this->SetTextColor(90,90,90);
                $this->Cell(0,5,$this->reportFooter,0,0,'L');
                if ($this->pageNumber) {
                    $this->SetY(-12);
                    $this->Cell(0,5,'Page '.$this->PageNo().' / '.$this->totalAlias,0,0,'R');
                }
            }
        };
        $p=$obj->pdf;
        if ($p->GetPageWidth()-2*$margin<45 || $p->GetPageHeight()-$margin-18<35) throw new InvalidArgumentException('Insufficient printable area.');
        $p->SetMargins($margin,$margin,$margin);
        $p->SetAutoPageBreak(false,18);
        $p->SetFont('Helvetica','',10);
        $p->totalAlias='PH_TOTAL_'.bin2hex(random_bytes(8));
        $p->AliasNbPages($p->totalAlias);
        $p->SetCreator('PHP_Helper PdfHelper V1');
        return $obj;
    }

    private function mutable(): void
    {
        if ($this->sealed) throw new LogicException('PDF already generated.');
    }
    private function beforePage(): void
    {
        $this->mutable();
        if ($this->pdf->PageNo()!==0) throw new LogicException('Configure header/footer/watermark before first page.');
    }
    private static function encode(string $s): string
    {
        if (strlen($s)>65536 || !preg_match('//u',$s) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$s)) throw new InvalidArgumentException('Invalid PDF text.');
        $s=str_replace(["\r\n","\r","\t"],["\n","\n","    "],$s);
        $v=@iconv('UTF-8','Windows-1252',$s);
        if ($v===false) throw new InvalidArgumentException('Text outside supported Windows-1252 font encoding.');
        return $v;
    }
    private function width(): float {return $this->pdf->GetPageWidth()-2*$this->margin;}
    private function bottom(): float {return $this->pdf->GetPageHeight()-18;}
    private function freshY(): float {return $this->margin+($this->pdf->reportHeader!==''?12:0);}
    private function lineText(string $s,string $style,float $size,float $max): string
    {
        $v=self::encode($s);
        $this->pdf->SetFont('Helvetica',$style,$size);
        if (str_contains($v,"\n") || $this->pdf->GetStringWidth($v)>$max-2) throw new InvalidArgumentException('Single-line PDF label too wide.');
        return $v;
    }
    public function addHeader(string $text): self
    {
        $this->beforePage();
        $this->pdf->reportHeader=$this->lineText($text,'B',12,$this->width());
        return $this;
    }
    public function addFooter(string $text='',bool $pageNumber=true): self
    {
        $this->beforePage();
        $this->pdf->reportFooter=$this->lineText($text,'',9,$this->width()-($pageNumber?35:0));
        $this->pdf->pageNumber=$pageNumber;
        return $this;
    }
    public function addWatermark(string $text): self
    {
        $this->beforePage();
        $this->pdf->watermark=$this->lineText($text,'B',25,$this->width());
        return $this;
    }
    public function addPage(): self
    {
        $this->mutable();
        $this->pdf->AddPage();
        return $this;
    }
    private function ensurePage(): void
    {
        if ($this->pdf->PageNo()===0) $this->addPage();
    }
    private function space(float $height): void
    {
        if ($height>$this->bottom()-$this->freshY()+0.001) throw new LengthException('Content block exceeds printable page height.');
        $this->ensurePage();
        if ($this->pdf->GetY()+$height>$this->bottom()+0.001) $this->addPage();
    }
    /** Wrap encoded text using actual FPDF glyph widths; break long tokens if needed. */
    private function lines(string $s,float $width): array
    {
        if ($width<=0) throw new InvalidArgumentException('Insufficient text width.');
        $out=[];
        foreach(explode("\n",$s) as $paragraph){
            $line='';$used=0.0;$lastSpace=-1;
            for($i=0,$len=strlen($paragraph);$i<$len;$i++){
                $ch=$paragraph[$i];$cw=$this->pdf->GetStringWidth($ch);
                if ($cw>$width) throw new LengthException('Column narrower than glyph.');
                if ($used+$cw>$width && $line!==''){
                    if($lastSpace>=0){
                        $out[]=substr($line,0,$lastSpace);
                        $line=substr($line,$lastSpace+1);$used=$this->pdf->GetStringWidth($line);
                        $lastSpace=-1;
                        if($used+$cw>$width && $line!==''){$out[]=$line;$line='';$used=0;}
                    }else{$out[]=$line;$line='';$used=0;}
                    if($ch===' ' && $line==='') continue;
                }
                if($ch===' ')$lastSpace=strlen($line);
                $line.=$ch;$used+=$cw;
            }
            $out[]=$line;
        }
        return $out;
    }
    private static function align(string $align): void
    {
        if (!in_array($align,['L','C','R'],true)) throw new InvalidArgumentException('Invalid text alignment.');
    }

    public function addText(string $text,float $size=11,bool $bold=false,string $align='L'): self
    {
        $this->mutable(); self::align($align);
        if (!is_finite($size)||$size<6||$size>36) throw new InvalidArgumentException('Invalid font size.');
        $p=$this->pdf;$style=$bold?'B':'';
        $p->SetFont('Helvetica',$style,$size);
        $lines=$this->lines(self::encode($text),$this->width()-2.5);
        $height=$size*25.4/72*1.4;
        foreach($lines as $line){
            $this->space($height);$p->SetFont('Helvetica',$style,$size);$p->SetTextColor(0);
            $p->SetX($this->margin);$p->Cell(0,$height,$line,0,1,$align);
        }
        $p->Ln(2);
        return $this;
    }

    /** Positional rows, optional explicit widths in mm and per-column alignment. */
    public function addTable(array $headers,iterable $data,?array $widths=null,?array $alignments=null): self
    {
        $this->mutable();
        $n=count($headers);
        if (!array_is_list($headers)||$n<1||$n>30) throw new InvalidArgumentException('Invalid table headers.');
        foreach($headers as $label) if(!is_string($label)||$label==='') throw new InvalidArgumentException('Table headers must be nonempty strings.');
        $widths??=array_fill(0,$n,$this->width()/$n);
        $alignments??=array_fill(0,$n,'L');
        if(!array_is_list($widths)||!array_is_list($alignments)||count($widths)!==$n||count($alignments)!==$n) throw new InvalidArgumentException('Table column configuration mismatch.');
        foreach($widths as $w) if ((!is_int($w)&&!is_float($w))||!is_finite((float)$w)||$w<8) throw new InvalidArgumentException('Invalid column width.');
        if(array_sum($widths)>$this->width()+0.001) throw new InvalidArgumentException('Table exceeds printable width.');
        foreach($alignments as $a) self::align($a);
        $p=$this->pdf;
        $prepare=function(array $row,bool $heading)use($p,$n,$widths):array{
            if(!array_is_list($row)||count($row)!==$n) throw new InvalidArgumentException('Table row width mismatch.');
            $p->SetFont('Helvetica',$heading?'B':'',10);
            $cells=[];$max=1;
            foreach($row as $i=>$v){
                if($v!==null&&!is_string($v)&&!is_int($v)&&!is_float($v)&&!is_bool($v)) throw new InvalidArgumentException('Invalid PDF table cell.');
                if(is_float($v)&&!is_finite($v))throw new InvalidArgumentException('Invalid numeric table cell.');
                $ls=$this->lines(self::encode($v===null?'':(is_bool($v)?($v?'1':'0'):(string)$v)),$widths[$i]-3);
                $cells[]=$ls;$max=max($max,count($ls));
            }
            return [$cells,4.8*$max+3];
        };
        $draw=function(array $prepared,bool $heading)use($p,$widths,$alignments):void{
            [$cells,$height]=$prepared;$x=$this->margin;$y=$p->GetY();
            $p->SetFont('Helvetica',$heading?'B':'',10);
            $p->SetDrawColor(185,195,206);$p->SetFillColor(234,239,246);$p->SetTextColor(24,34,48);
            foreach($cells as $i=>$lines){
                $p->Rect($x,$y,$widths[$i],$height,$heading?'DF':'D');
                foreach($lines as $j=>$line){
                    $p->SetXY($x+0.5,$y+1.5+$j*4.8);
                    $p->Cell($widths[$i]-1,4.8,$line,0,0,$heading?'L':$alignments[$i]);
                }
                $x+=$widths[$i];
            }
            $p->SetY($y+$height);
        };
        $heading=$prepare($headers,true);
        $fresh=$this->bottom()-$this->freshY();
        if($heading[1]>$fresh) throw new LengthException('Table header too tall.');
        $started=false;
        foreach($data as $row){
            if(!is_array($row))throw new InvalidArgumentException('Table rows must be arrays.');
            $prepared=$prepare($row,false);
            if($heading[1]+$prepared[1]>$fresh+0.001)throw new LengthException('Table row cannot fit with header on one page.');
            if(!$started){
                $this->space($heading[1]+$prepared[1]);$draw($heading,true);$started=true;
            }elseif($p->GetY()+$prepared[1]>$this->bottom()+0.001){
                $this->addPage();$draw($heading,true);
            }
            $draw($prepared,false);
        }
        if(!$started){$this->space($heading[1]);$draw($heading,true);}
        $p->Ln(3);
        return $this;
    }

    /** Trusted local JPEG/PNG only; do not pass untrusted upload paths or remote URLs. */
    public function addImage(string $path,float $width=35): self
    {
        $this->mutable();
        if($path===''||str_contains($path,'://')||str_contains($path,"\0")||is_link($path)||!is_file($path)||!is_readable($path)||filesize($path)>5*1024*1024)throw new InvalidArgumentException('Invalid local PDF image.');
        if(!is_finite($width)||$width<=0||$width>$this->width())throw new InvalidArgumentException('Invalid image width.');
        $info=@getimagesize($path);
        if($info===false||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>10000000)throw new InvalidArgumentException('Unsupported image.');
        $height=$width*$info[1]/$info[0];
        $this->space($height);
        $p=$this->pdf;$y=$p->GetY();
        $p->Image($path,$this->margin,$y,$width,$height,$info[2]===IMAGETYPE_JPEG?'jpg':'png');
        $p->SetY($y+$height+3);
        return $this;
    }

    public function generate(): string
    {
        if($this->binary!==null)return $this->binary;
        $this->ensurePage();
        $this->sealed=true;
        return $this->binary=$this->pdf->Output('S');
    }

    /** Exclusive creation: no overwrite, private trusted paths only. */
    public function save(string $path): int
    {
        if($path===''||str_contains($path,'://')||str_contains($path,"\0")||is_link($path))throw new InvalidArgumentException('Invalid local PDF path.');
        $data=$this->generate();
        $f=@fopen($path,'xb');if($f===false)throw new RuntimeException('Cannot create PDF file.');
        $ok=false;
        try{
            $n=strlen($data);$offset=0;
            while($offset<$n){$written=fwrite($f,substr($data,$offset,65536));if($written===false||$written===0)throw new RuntimeException('PDF write failed.');$offset+=$written;}
            if(!fflush($f))throw new RuntimeException('PDF flush failed.');
            $ok=true;return $n;
        }finally{fclose($f);if(!$ok)@unlink($path);}
    }
    private function send(string $filename,bool $inline): never
    {
        if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,119}\.pdf\z/i',$filename))throw new InvalidArgumentException('Invalid PDF filename.');
        if(headers_sent()||ob_get_length()>0)throw new LogicException('Send PDF before output.');
        $data=$this->generate();
        header('Content-Type: application/pdf');
        header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.$filename.'"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $data;exit;
    }
    public function preview(string $filename='document.pdf'): never {$this->send($filename,true);}
    public function download(string $filename='document.pdf'): never {$this->send($filename,false);}
}
