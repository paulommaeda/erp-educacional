<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Pdf;

use EducacionalERP\Application\StudentRoster;

final class StudentRosterPdf extends SchoolReportPdf
{
    private const MARGIN=5;
    private const PAGE_WIDTH=287; // A4 landscape, with 5 mm margins.
    private const WIDTHS=[
        10,25,26,14,16,22,23,21,22,24,22,20,18,24,
        24,25,23,25,48, // Aluno
        24,25,23,25,48, // Pai
        24,25,23,25,48, // Mãe
        24,25,23,25,48, // Outro responsável
    ];
    private const LINE_HEIGHT=3;
    private float $bodyStart;
    private array $widths;
    private array $headings;

    private function __construct(array $school,?string $logo)
    {
        parent::__construct('L',self::MARGIN,$school,$logo,'Alunos');
        $this->cMargin=.8;
    }

    private static function width(array $fields): int
    {
        return array_sum(array_map(static fn(int $field): int => self::WIDTHS[$field], $fields));
    }

    private static function panels(array $fields): array
    {
        $panels=[];
        $panel=[];
        $identity=array_values(array_intersect($fields,[0,1]));
        foreach(StudentRoster::fieldGroups($fields) as $group){
            if($panel && self::width([...$panel,...$group])>self::PAGE_WIDTH){
                $panels[]=$panel;
                $panel=$identity;
            }
            $panel=[...$panel,...$group];
        }
        return [...$panels,$panel];
    }

    private function startPanel(array $fields): void
    {
        $this->headings=StudentRoster::headings($fields);
        $scale=self::PAGE_WIDTH/self::width($fields);
        $this->widths=array_map(static fn(int $field): float => self::WIDTHS[$field]*$scale, $fields);
        $this->AddPage();
    }

    public static function render(array $students,array $school,?array $fields=null):string
    {
        return self::withLogo($school,'o relatório Alunos',static function(?string $logo) use($students,$school,$fields){
            $pdf=new self($school,$logo);
            $fields??=StudentRoster::fields(null);
            $positions=array_flip($fields);
            foreach(self::panels($fields) as $panel){
                $pdf->startPanel($panel);
                $columns=array_map(static fn(int $field): int => $positions[$field], $panel);
                $pdf->body($students,$columns);
            }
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

    private function body(array $students,array $columns):void
    {
        $this->SetFont('Helvetica','',7);
        if(!$students){
            $this->Cell(array_sum($this->widths),8,$this->encode('Nenhum aluno encontrado para os filtros selecionados.'),0,1,'C');
            return;
        }
        foreach($students as $index=>$student){
            $lines=[];
            foreach($student as $rowIndex=>$row){
                $cells=array_map(static fn(int $column): string => $row[$column], $columns);
                if($rowIndex===0 || count(array_filter($cells,static fn(string $cell): bool => $cell!==''))>0){
                    $lines[]=$this->layout($cells);
                }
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
