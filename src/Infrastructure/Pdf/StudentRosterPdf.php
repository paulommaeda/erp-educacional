<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Pdf;

use EducacionalERP\Application\StudentRoster;

final class StudentRosterPdf extends SchoolReportPdf
{
    private const MARGIN=5;
    private const TABLE_WIDTH=287;
    private const LINE_HEIGHT=3;
    private float $bodyStart;
    private array $widths;
    private array $headings;
    private int $part=1;
    private int $parts=1;

    private function __construct(array $school,?string $logo)
    {
        parent::__construct('L',self::MARGIN,$school,$logo,'Alunos');
        $this->cMargin=.8;
    }

    private function columns(array $columns):void
    {
        $this->headings=array_column($columns,1);
        $widths=array_column($columns,2);
        $scale=self::TABLE_WIDTH/array_sum($widths);
        $this->widths=array_map(static fn(int $width)=>$width*$scale,$widths);
    }

    /** Repeat RA and name across parts only when the operator selected them. */
    private static function parts(array $columns):array
    {
        $identity=array_intersect_key($columns,[0=>true,1=>true]);
        $base=array_sum(array_column($identity,2));$width=$base;
        $current=$identity;$parts=[];
        foreach(array_diff_key($columns,$identity) as $field=>$column){
            if($width+$column[2]>self::TABLE_WIDTH){
                $parts[]=$current;
                $current=$identity;
                $width=$base;
            }
            $current[$field]=$column;
            $width+=$column[2];
        }
        $parts[]=$current;
        return $parts;
    }

    public static function render(array $students,array $school,?array $fields=null):string
    {
        return self::withLogo($school,'o relatório Alunos',static function(?string $logo) use($students,$school,$fields){
            $columns=StudentRoster::presentation($fields??StudentRoster::fields(null));
            $positions=array_flip(array_keys($columns));
            $parts=self::parts($columns);
            if(!$students)$parts=array_slice($parts,0,1);
            $pdf=new self($school,$logo);
            $pdf->parts=count($parts);
            foreach($parts as $index=>$part){
                $pdf->part=$index+1;
                $pdf->columns($part);
                $pdf->AddPage();
                $selected=array_intersect_key($positions,$part);
                $pdf->body($students,$selected);
            }
            return $pdf->Output('S');
        });
    }

    public function Header()
    {
        $this->schoolHeader(13);
        $this->SetFont('Helvetica','B',7.5);
        if($this->parts>1)$this->Cell(self::TABLE_WIDTH,5,$this->encode('Parte '.$this->part.' de '.$this->parts),0,1,'R');
        [$cells,$height]=$this->layout($this->headings);
        $this->drawRow($cells,$height,232);
        $this->bodyStart=$this->GetY();
    }

    private function body(array $students,array $selected):void
    {
        $this->SetFont('Helvetica','',7);
        if(!$students){
            $this->Cell(array_sum($this->widths),8,$this->encode('Nenhum aluno encontrado para os filtros selecionados.'),0,1,'C');
            return;
        }
        foreach($students as $index=>$student){
            $lines=[];
            foreach($student as $rowIndex=>$row){
                $cells=array_map(static fn(int $position)=>$row[$position],array_values($selected));
                if($rowIndex===0||implode('',$cells)!=='')$lines[]=$this->layout($cells);
            }
            $height=array_sum(array_column($lines,1));
            if($this->GetY()+$height>$this->PageBreakTrigger&&$height<=$this->PageBreakTrigger-$this->bodyStart){
                $this->AddPage();
            }
            foreach($lines as [$cells,$lineHeight]){
                if($this->GetY()+$lineHeight>$this->PageBreakTrigger)$this->AddPage();
                $this->drawRow($cells,$lineHeight,$index%2===0?247:255);
            }
        }
    }

    private function layout(array $row):array
    {
        $cells=array_map(fn(string $value,float $width)=>$this->wrap($value,$width),$row,$this->widths);
        return [$cells,2+max(array_map('count',$cells))*self::LINE_HEIGHT];
    }

    private function drawRow(array $cells,float $height,int $fill):void
    {
        $x=self::MARGIN;
        $y=$this->GetY();
        $this->SetFillColor($fill);
        foreach($cells as $column=>$lines){
            $width=$this->widths[$column];
            $this->Rect($x,$y,$width,$height,'F');
            $this->SetXY($x,$y+1);
            $this->MultiCell($width,self::LINE_HEIGHT,implode("\n",$lines),0,'L');
            $x+=$width;
        }
        $this->SetXY(self::MARGIN,$y+$height);
    }
}
