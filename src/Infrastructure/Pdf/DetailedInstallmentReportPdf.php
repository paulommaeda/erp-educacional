<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Pdf;

use EducacionalERP\Application\InstallmentReport;

final class DetailedInstallmentReportPdf extends SchoolReportPdf
{
    private const WIDTHS=[19,65,29,25,25,25,27,23,23,26];
    private const LINE_HEIGHT=4;
    private const STATUS_COLORS=['baixado'=>[22,101,52],'vencido'=>[153,27,27],'em_aberto'=>[133,77,14]];

    private function __construct(array $school,?string $logo)
    {
        parent::__construct('L',5,$school,$logo,InstallmentReport::DETAIL_TITLE);
    }

    public static function render(array $rows,array $school):string
    {
        return self::withLogo($school,'o relatório Parcelas detalhadas',static function(?string $logo)use($rows,$school){
            $pdf=new self($school,$logo);
            $pdf->AddPage();
            if(!$rows){
                $pdf->Cell(array_sum(self::WIDTHS),8,$pdf->encode('Nenhuma parcela encontrada para os filtros selecionados.'),0,1,'C');
            }
            foreach($rows as $index=>$row)$pdf->row($row['columns'],$index%2===0?247:255,$row['status']);
            return $pdf->Output('S');
        });
    }

    public function Header()
    {
        $this->schoolHeader(13);
        $this->SetFont('Helvetica','B',11);
        $this->Cell(array_sum(self::WIDTHS),7,$this->encode(InstallmentReport::DETAIL_TITLE),0,1);
        $this->SetFont('Helvetica','B',8.5);
        $this->row(InstallmentReport::DETAIL_COLUMNS,232);
        $this->SetFont('Helvetica','',8.5);
    }

    private function row(array $values,int $fill,?string $status=null):void
    {
        $cells=array_map(fn(string $value,int $width)=>$this->wrap($value,$width),$values,self::WIDTHS);
        $height=3+max(array_map('count',$cells))*self::LINE_HEIGHT;
        if($status!==null&&$this->GetY()+$height>$this->PageBreakTrigger)$this->AddPage();
        $x=$this->margin;$y=$this->GetY();
        $this->SetFillColor($fill);
        foreach($cells as $column=>$lines){
            $width=self::WIDTHS[$column];
            $this->Rect($x,$y,$width,$height,'F');
            if($column===8&&$status!==null)$this->SetTextColor(...self::STATUS_COLORS[$status]);
            $this->SetXY($x,$y+1.5);
            $align=$column<3?'L':($column===7||$column===8?'C':'R');
            $this->MultiCell($width,self::LINE_HEIGHT,implode("\n",$lines),0,$align);
            if($column===8&&$status!==null)$this->SetTextColor(25,25,25);
            $x+=$width;
        }
        $this->SetXY($this->margin,$y+$height);
    }
}
