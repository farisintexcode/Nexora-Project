<?php

namespace App\Services\Imports;

use App\Services\Tasks\TaskDetailColumns;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** M04: the blank IWK workbook for Upload Task, followed by the Admin's custom columns in use. It has no example rows, so nothing in it can become a task by accident. */
class TaskUploadTemplate
{
    public const FILE_NAME = 'nexora-task-upload-template.xlsx';

    /**
     * The IWK task workbook columns in file order; each is a review target. ID is the task ID and the only required column.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'ID', 'Exclude', 'IWK\'s Special Instruction', 'DCA File type', 'DCA Name', 'DCA Code',
        'State', 'Cost code', 'UO', 'LA Name', 'bill no', 'ServiceLevel',
        'New SAN', 'Old SAN', 'Owner1', 'Owner2', 'Property Status', 'Prop Addr1',
        'Prop Addr2', 'Prop Addr3', 'Prop Addr4', 'Prop Addr5', 'Building', 'Building ID',
        'Roadname', 'Taman', 'Post Code', 'Suburb', 'MailName1', 'MailName2',
        'Mail Add1', 'Mail Add2', 'Mail Add3', 'Mail Add4', 'Class', 'Range',
        'Arrears', 'Current Balance', 'Balance as at 25/10/2026', 'Balance as per copy bill', 'Diff between bal as per copy bill & bal@25/10/2026', '3% Administration Fee',
        'LOD Fee', 'Total Payable Amount', 'Owner1 NRIC', 'Owner2 NRIC', 'Customer\'s Telephone No', 'Customer\'s Mobile No',
        'Customer\'s Email', 'ICNOs', 'ArrPhone', 'Ebill Registration Status', 'Ebill Name', 'Ebill IC No',
        'Ebill Mobile No', 'Ebill Land Line No', 'Ebill Email', 'LA_Name', 'LA_New IC', 'LA_Old IC',
        'LA_Mobile', 'LA_Other No', 'LA_Email Add', 'Water_Name', 'Water_New IC', 'Water_Old IC',
        'Water_Mobile', 'Water_Other No1', 'Water_Other No2', 'Water_Email Add', 'EGHL_Customer Name', 'EGHL_Customer Phone',
        'EGHL_Customer Email', 'Jompay_Customer Phone', 'Jompay_Customer Email', '1st visit-Date of Bill & Notice/LOD was served', 'Agent\'s Name', 'F/UP-Date of Reminder Notice/LOD was served',
        'Mode of soft approach', 'Soft approach Date', 'Occupier (Owner/Tenant)', 'Ownername correct (Yes/No)', 'Please specify correct ownername', 'Owner\'s tel no',
        'Owner\'s mobile no', 'Owner\'s fax no', 'Owner\'s email', 'Tenant\'s name', 'Tenant\'s tel no', 'Tenant\'s mobile no',
        'Tenant\'s fax no', 'Tenant\'s email', 'Occupier Nationality', 'Number of visitation', 'Number of follow-up calls', 'Property usage',
        'Property type', 'Name of shop/company', 'Nature of business', 'DR Code', 'Reason customer refuse to pay IWK bill', 'Remarks',
        'Scan via DCA Tracking System (Y/N)', 'Reason if copy bill not scan via DCA Tracking system',
    ];

    public const REQUIRED = ['ID'];

    /**
     * What a column fills in Nexora, beyond being kept with the task. Columns not listed are kept as imported details only.
     *
     * @var array<string, string>
     */
    public const USES = [
        'ID' => 'Task ID. Must end in a number that is unique within the assignment. FG001 is read as 1.',
        'IWK\'s Special Instruction' => 'Task instructions.',
        'State' => 'Property state.',
        'bill no' => 'Account number and customer reference. One open task per account in each assignment.',
        'New SAN' => 'Meter number. Also the account number when bill no is blank.',
        'Old SAN' => 'Meter number when New SAN is blank.',
        'Owner1' => 'Customer name.',
        'Prop Addr1' => 'Property address, joined with Prop Addr2 to Prop Addr5.',
        'Building' => 'Property building.',
        'Post Code' => 'Property postcode.',
        'Total Payable Amount' => 'Outstanding balance in RM. The Rider sees this.',
        'Customer\'s Mobile No' => 'Customer phone.',
        'Customer\'s Email' => 'Customer email.',
    ];

    private const REQUIRED_COLOUR = 'FFFB8500';

    private const OPTIONAL_COLOUR = 'FFDCE7ED';

    /**
     * Writes the workbook to a temporary file and returns its path. The caller removes the file.
     */
    public function write(): string
    {
        $book = new Spreadsheet;
        try {
            $this->fillTasksSheet($book->getActiveSheet());
            $this->fillGuideSheet($book->createSheet());
            $book->setActiveSheetIndex(0);
            $path = tempnam(sys_get_temp_dir(), 'task-template-');
            (new Xlsx($book))->save($path);

            return $path;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function fillTasksSheet(Worksheet $sheet): void
    {
        $sheet->setTitle('Tasks');
        foreach ([...self::COLUMNS, ...TaskDetailColumns::activeCustom()] as $index => $name) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($column.'1', $name);
            $sheet->getStyle($column.'1')->getFont()->setBold(true);
            $sheet->getStyle($column.'1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(in_array($name, self::REQUIRED, true) ? self::REQUIRED_COLOUR : self::OPTIONAL_COLOUR);
            $sheet->getColumnDimension($column)->setWidth(max(14, min(40, mb_strlen($name) + 4)));
            // Text keeps the leading zeros of IC numbers, phone numbers and account numbers.
            $sheet->getStyle($column.':'.$column)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        $sheet->freezePane('B2');
    }

    private function fillGuideSheet(Worksheet $sheet): void
    {
        $sheet->setTitle('Guide');
        $sheet->fromArray(['Column', 'Required', 'Used in Nexora'], null, 'A1');
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
        $row = 2;
        foreach ([...self::COLUMNS, ...TaskDetailColumns::activeCustom()] as $name) {
            $use = in_array($name, self::COLUMNS, true) ? (self::USES[$name] ?? 'Kept with the task as an imported detail.') : 'Custom column added in Nexora. Kept with the task and shown to the Rider.';
            $sheet->fromArray([$name, in_array($name, self::REQUIRED, true) ? 'Required' : 'Optional', $use], null, "A{$row}");
            $row++;
        }
        $sheet->setCellValue('A'.($row + 1), 'Type one task per row on the Tasks sheet, starting at row 2. Keep the headers in row 1. The orange header is required.');
        $sheet->getColumnDimension('A')->setWidth(50);
        $sheet->getColumnDimension('B')->setWidth(12);
        $sheet->getColumnDimension('C')->setWidth(90);
    }
}
