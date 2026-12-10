<?php

namespace App\Services;

use App\Models\Project;

class ProjectReportPdfService
{
    private array $commands = [];

    public function render(Project $project, array $report): string
    {
        $this->commands = [];
        $this->text(40, 805, 18, 'Project Report', true);
        $this->text(40, 782, 12, $project->name, true);
        $this->text(40, 765, 9, sprintf('%s to %s | %s | %d%% complete',
            $project->start_date?->format('d M Y') ?? '-',
            $project->end_date?->format('d M Y') ?? '-',
            $project->status,
            $project->progress
        ));

        $this->section(720, 'Time Summary');
        $this->metric(50, 690, 'Estimated', $report['time_summary']['estimated_hours'].' hrs');
        $this->metric(220, 690, 'Actual', $report['time_summary']['actual_hours'].' hrs');
        $this->metric(390, 690, 'Remaining', $report['time_summary']['remaining_hours'].' hrs');

        $this->section(625, 'Module Progress');
        $y = 600;
        foreach ($report['module_progress']['counts'] as $status => $count) {
            $this->text(55, $y, 10, $status);
            $this->text(260, $y, 10, (string) $count, true);
            $y -= 22;
        }

        $this->section(480, 'Task Status');
        $y = 455;
        foreach ($report['task_status'] as $status => $item) {
            $this->text(55, $y, 10, $status);
            $this->text(260, $y, 10, $item['count'].' ('.$item['percentage'].'%)', true);
            $y -= 22;
        }

        $this->text(40, 65, 8, 'Generated on '.now()->format('d M Y h:i A').' by '.config('app.name'));

        return $this->document(implode("\n", $this->commands));
    }

    private function section(float $y, string $title): void
    {
        $this->commands[] = "40 {$y} 515 1 re f";
        $this->text(40, $y + 12, 12, $title, true);
    }

    private function metric(float $x, float $y, string $label, string $value): void
    {
        $this->text($x, $y, 9, $label);
        $this->text($x, $y - 22, 15, $value, true);
    }

    private function text(float $x, float $y, int $size, string $value, bool $bold = false): void
    {
        $font = $bold ? 'F2' : 'F1';
        $safe = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: $value;
        $safe = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $safe);
        $this->commands[] = "BT /{$font} {$size} Tf {$x} {$y} Td ({$safe}) Tj ET";
    }

    private function document(string $stream): string
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($number + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
