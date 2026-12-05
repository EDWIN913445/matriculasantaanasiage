<?php
declare(strict_types=1);

// Minimal OPC ZIP container, using stored entries. No extension or temporary web-writable files.
function reportZip(array $files): string {
    $data='';$directory='';$count=0;
    foreach($files as $name=>$body){
        $crc=crc32($body);$length=strlen($body);$offset=strlen($data);$n=strlen($name);
        $data.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$length,$length,$n,0).$name.$body;
        $directory.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$length,$length,$n,0,0,0,0,0,$offset).$name;$count++;
    }
    return $data.$directory.pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($directory),strlen($data),0);
}
function reportXml(string $s): string {return htmlspecialchars(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u','',$s),ENT_XML1|ENT_QUOTES,'UTF-8');}
function excelColumn(int $n): string {$s='';do{$s=chr(65+$n%26).$s;$n=intdiv($n,26)-1;}while($n>=0);return $s;}
function reportXlsx(array $r): string {
    $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $meta=[$r['institution'].' · '.$r['title'],'Documento interno de I.E. Santa Ana, Chincha Alta','Emitido: '.$r['issued'].' · Usuario: '.$r['actor'],...$r['context'],'Total: '.count($r['rows']).' registros'];
    $headerRow=count($meta)+1;$endRow=$headerRow+count($r['rows']);$last=excelColumn(count($r['headers'])-1);$xml='';$rownum=0;
    $cols='';$columnWidths=[];foreach($r['headers'] as $i=>$h){$max=mb_strlen($h);foreach($r['rows'] as $row)$max=max($max,mb_strlen((string)$row[$i]));$width=count($r['headers'])>20?($i===0?25:($i===1?45:6)):min(48,max(10,$max+2));$columnWidths[]=$width;$cols.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$width.'" customWidth="1"/>';}
    $all=[...array_map(fn($v)=>[$v],$meta),$r['headers'],...$r['rows']];
    if(!empty($r['notes']))foreach($r['notes'] as $note)$all[]=[$note];
    foreach($all as $row){$rownum++;$lines=1;foreach($row as $i=>$value){$w=$rownum<$headerRow||$rownum>$endRow?array_sum($columnWidths):$columnWidths[$i];$lines=max($lines,(int)ceil(mb_strwidth((string)$value)*1.2/max(1,$w-2)));}$xml.='<row r="'.$rownum.'" ht="'.max(18,$lines*15).'" customHeight="1">';
        foreach($row as $col=>$v){$ref=excelColumn($col).$rownum;$style=$rownum===$headerRow?1:0;
            if($rownum>$headerRow&&$rownum<=$endRow&&isset($r['types'][$col])&&$v!==''){$v=(strtotime($v.' UTC')-strtotime('1899-12-30 UTC'))/86400;$style=2;}
            if(is_int($v)||is_float($v))$xml.='<c r="'.$ref.'" s="'.$style.'" t="n"><v>'.$v.'</v></c>';
            else $xml.='<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.reportXml((string)$v).'</t></is></c>';
        }$xml.='</row>';
    }
    $merges='';for($i=1;$i<$headerRow;$i++)$merges.='<mergeCell ref="A'.$i.':'.$last.$i.'"/>';
    if(!empty($r['notes']))for($i=$endRow+1;$i<=$rownum;$i++)$merges.='<mergeCell ref="A'.$i.':'.$last.$i.'"/>';
    $merges='<mergeCells count="'.(count($meta)+count($r['notes']??[])).'">'.$merges.'</mergeCells>';
    $rels='http://schemas.openxmlformats.org/package/2006/relationships';$office='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $files=[
        '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels'=>'<Relationships xmlns="'.$rels.'"><Relationship Id="rId1" Type="'.$office.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml'=>'<workbook xmlns="'.$ns.'" xmlns:r="'.$office.'"><sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Reporte!$'.$headerRow.':$'.$headerRow.'</definedName></definedNames></workbook>',
        'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="'.$rels.'"><Relationship Id="rId1" Type="'.$office.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$office.'/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml'=>'<styleSheet xmlns="'.$ns.'"><numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd hh:mm:ss"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF17664B"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml'=>'<worksheet xmlns="'.$ns.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$last.$rownum.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$headerRow.'" topLeftCell="A'.($headerRow+1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'.$cols.'</cols><sheetData>'.$xml.'</sheetData><autoFilter ref="A'.$headerRow.':'.$last.$endRow.'"/>'.$merges.'<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/></worksheet>'
    ];return reportZip($files);
}

require_once __DIR__.'/vendor/tfpdf/font/unifont/ttfonts.php';
require_once __DIR__.'/vendor/tfpdf/tfpdf.php';
class SchoolReportPdf extends tFPDF {
    public array $report;public array $widths=[];public float $fontSize=8;public float $lineHeight=4;
    public function lines(string $value,float $width): array {
        // Ajuste por palabras; solo una palabra más ancha que la columna se corta por caracteres.
        $result=[];
        foreach(explode("\n",str_replace("\r",'',str_replace("\t",' ',$value))) as $paragraph){
            $line='';
            foreach(preg_split('/(?<= )/u',$paragraph) as $word){
                if($line!==''&&$this->GetStringWidth(rtrim($line.$word))>$width){$result[]=rtrim($line);$line='';}
                if($this->GetStringWidth(rtrim($word))<=$width){$line.=$word;continue;}
                foreach(mb_str_split($word) as $c){if($line!==''&&$this->GetStringWidth($line.$c)>$width){$result[]=$line;$line='';}$line.=$c;}
            }
            $result[]=rtrim($line);
        }
        return $result;
    }
    public function tableRow(array $row,bool $header=false): void {
        $wrapped=[];$max=1;foreach($row as $i=>$v){$wrapped[$i]=$this->lines((string)$v,$this->widths[$i]-2);$max=max($max,count($wrapped[$i]));}
        $height=$max*$this->lineHeight+2;
        if(!$header&&$this->GetY()+$height>195)$this->AddPage();
        $x=10;$y=$this->GetY();$recess=!$header&&in_array('Recreo',$row,true);$this->SetFillColor($header?225:($recess?253:255),$header?239:($recess?243:255),$header?231:($recess?223:255));
        foreach($wrapped as $i=>$lines){$w=$this->widths[$i];$this->Rect($x,$y,$w,$height,'DF');$this->SetXY($x+1,$y+1);foreach($lines as $line){$this->SetX($x+1);$this->Cell($w-2,$this->lineHeight,$line,0,2);}$x+=$w;}$this->SetXY(10,$y+$height);
    }
    public function Header(): void {
        $this->SetFont('School','',12);$this->SetTextColor(20,80,59);$this->MultiCell(277,6,$this->report['institution'].' · '.$this->report['title']);
        $this->SetFont('School','',8);$this->SetTextColor(40,40,40);$this->MultiCell(277,4,'Documento interno de I.E. Santa Ana, Chincha Alta · Emitido: '.$this->report['issued'].' · Usuario: '.$this->report['actor']);
        foreach($this->report['context'] as $line)$this->MultiCell(277,4,$line);
        $this->Cell(277,5,$this->report['count_label']??count($this->report['rows']).' registros',0,1);$this->SetFont('School','',$this->fontSize);$this->tableRow($this->report['headers'],true);
    }
    public function Footer(): void {$this->SetY(-10);$this->SetFont('School','',7);$this->Cell(277,4,'I.E. Santa Ana, Chincha Alta · Documento interno · Página '.$this->PageNo(),0,0,'R');}
}
function reportPdf(array $r): string {
    // Horario personal: cuadrícula semanal (horas × días) en lugar de la lista usada por XLSX/CSV.
    if(!empty($r['grid']['rows']))$r=[...$r,'headers'=>$r['grid']['headers'],'rows'=>$r['grid']['rows'],'notes'=>[...($r['grid']['notes']??[]),...($r['notes']??[])],'count_label'=>count($r['grid']['rows']).' franjas · lunes a viernes','grid_widths'=>true];
    $pdf=new SchoolReportPdf('L','mm','A4');$pdf->SetMargins(10,8,10);$pdf->SetAutoPageBreak(false);$pdf->report=$r;
    $pdf->AddFont('School','','DejaVuSansCondensed.ttf',true);$n=count($r['headers']);
    if($n>20){$pdf->widths=[25,55,...array_fill(0,$n-2,197/($n-2))];$pdf->fontSize=6;$pdf->lineHeight=3;}
    elseif(!empty($r['grid_widths'])){$pdf->widths=[27,...array_fill(0,$n-1,250/max(1,$n-1))];$pdf->lineHeight=4.2;}
    else {$weights=[];foreach($r['headers'] as $i=>$h){$m=mb_strlen($h);foreach($r['rows'] as $row)$m=max($m,mb_strlen((string)$row[$i]));$weights[]=min(48,max(12,$m));}$sum=array_sum($weights);$pdf->widths=array_map(fn($w)=>277*$w/$sum,$weights);}
    $pdf->AddPage();$pdf->SetDrawColor(190,200,195);foreach($r['rows'] as $row)$pdf->tableRow($row);
    if(!$r['rows'])$pdf->MultiCell(277,6,'Sin registros para los filtros seleccionados.');
    foreach($r['notes']??[] as $note){$pdf->SetFont('School','',7);$h=count($pdf->lines($note,277))*4;if($pdf->GetY()+$h>195)$pdf->AddPage();$pdf->MultiCell(277,4,$note);}
    return $pdf->Output('S');
}
function sendSchoolReport(PDO $db,array $q): never {
    $format=choice(required($q,'format'),['pdf','xlsx','csv']);
    $r=transaction($db,fn()=>schoolReport($db,$q));
    if($format==='pdf'){$body=reportPdf($r);$type='application/pdf';}
    elseif($format==='xlsx'){$body=reportXlsx($r);$type='application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';}
    else{$stream=fopen('php://temp','r+');fwrite($stream,"\xEF\xBB\xBF");foreach([$r['headers'],...$r['rows']] as $row)fputcsv($stream,array_map(fn($s)=>preg_match('/^[\s]*[=+@-]/u',(string)$s)?"'".$s:$s,$row),',','"','');rewind($stream);$body=stream_get_contents($stream);fclose($stream);$type='text/csv; charset=utf-8';}
    auditEvent($db,'report.'.$format,$q['kind']);
    header('Content-Type: '.$type);header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="santa-ana-'.$q['kind'].'.'.$format.'"');header('Content-Length: '.strlen($body));echo $body;exit;
}
