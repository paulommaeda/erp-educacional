<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Pdf;

use EducacionalERP\Application\StudentRoster;

final class StudentRosterPdf extends SchoolReportPdf
{
    private const MARGIN=5;
    private const WIDTHS=[10,25,26,14,16,22,23,21,22,24,22,20,18,24];
    private const LINE_HEIGHT=3;
    private float $bodyStart;
    private array $widths;
    private array $headings;

    private function __construct(array $school,?string $logo,array $fields)
    {
        parent::__construct('L',self::MARGIN,$school,$logo,'Alunos');
        $this->cMargin=.8;
        $selected=array_fill_keys($fields,true);
        $this->headings=array_values(array_intersect_key(StudentRoster::COLUMNS,$selected));
        $widths=array_intersect_key(self::WIDTHS,$selected);
        $scale=array_sum(self::WIDTHS)/array_sum($widths);
        $this->widths=array_values(array_map(static fn(int $width)=>$width*$scale,$widths));
    }

    public static function render(array $students,array $school,?array $fields=null):string
    {
        return self::withLogo($school,'o relatório Alunos',static function(?string $logo) use($students,$school,$fields){
            $pdf=new self($school,$logo,$fields??StudentRoster::fields(null));
            $pdf->AddPage();
            $pdf->body($students);
            return $pdf->Output('S');
        });
    }

    public function Header()
    {
        $this->schoolHeader(13);
        $this->SetFont('Helvetica','B',7.5);
        [$cells,$height]=$this->layout($this->headings);
        $this->drawRow($cells,$height,232);
        $this->bodyStart=$this->GetY();
    }

    private function body(array $students):void
    {
        $this->SetFont('Helvetica','',7);
        if(!$students){
            $this->Cell(array_sum($this->widths),8,$this->encode('Nenhum aluno encontrado para os filtros selecionados.'),0,1,'C');
            return;
        }
        foreach($students as $index=>$student){
            $lines=array_map(fn(array $row)=>$this->layout($row),$student);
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
