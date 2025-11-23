<?php

namespace App\Http\Controllers;

use App\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;

class TodoController extends Controller
{
    /**
     * Create a new todo item
     */
    public function store(Request $request)
    {
        // Validasi input
        $validator = Validator::make($request->all(), Todo::rules());

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Create todo
        $todo = Todo::create([
            'title' => $request->title,
            'assignee' => $request->assignee,
            'due_date' => $request->due_date,
            'time_tracked' => $request->time_tracked ?? 0,
            'status' => $request->status ?? 'pending',
            'priority' => $request->priority,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Todo created successfully',
            'data' => $todo
        ], 201);
    }

    /**
     * Get all todos and generate Excel report
     */
    public function exportExcel(Request $request)
    {
        // Build query dengan filter
        $query = Todo::query();

        // Filter by title (partial match)
        if ($request->has('title')) {
            $query->where('title', 'like', '%' . $request->title . '%');
        }

        // Filter by assignee (multiple values)
        if ($request->has('assignee')) {
            $assignees = explode(',', $request->assignee);
            $query->whereIn('assignee', $assignees);
        }

        // Filter by due_date (range)
        if ($request->has('start') && $request->has('end')) {
            $query->whereBetween('due_date', [$request->start, $request->end]);
        } elseif ($request->has('start')) {
            $query->where('due_date', '>=', $request->start);
        } elseif ($request->has('end')) {
            $query->where('due_date', '<=', $request->end);
        }

        // Filter by time_tracked (range)
        if ($request->has('min') && $request->has('max')) {
            $query->whereBetween('time_tracked', [$request->min, $request->max]);
        } elseif ($request->has('min')) {
            $query->where('time_tracked', '>=', $request->min);
        } elseif ($request->has('max')) {
            $query->where('time_tracked', '<=', $request->max);
        }

        // Filter by status (multiple values)
        if ($request->has('status')) {
            $statuses = explode(',', $request->status);
            $query->whereIn('status', $statuses);
        }

        // Filter by priority (multiple values)
        if ($request->has('priority')) {
            $priorities = explode(',', $request->priority);
            $query->whereIn('priority', $priorities);
        }

        // Get filtered todos
        $todos = $query->get();

        // Create Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Set header
        $sheet->setCellValue('A1', 'Title');
        $sheet->setCellValue('B1', 'Assignee');
        $sheet->setCellValue('C1', 'Due Date');
        $sheet->setCellValue('D1', 'Time Tracked');
        $sheet->setCellValue('E1', 'Status');
        $sheet->setCellValue('F1', 'Priority');

        // Style header
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 12,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'C41E3A'],
            ],
        ];
        $sheet->getStyle('A1:F1')->applyFromArray($headerStyle);

        // Populate data
        $row = 2;
        $totalTimeTracked = 0;

        foreach ($todos as $todo) {
            $sheet->setCellValue('A' . $row, $todo->title);
            $sheet->setCellValue('B' . $row, $todo->assignee ?? '-');
            $sheet->setCellValue('C' . $row, $todo->due_date->format('Y-m-d'));
            $sheet->setCellValue('D' . $row, $todo->time_tracked);
            $sheet->setCellValue('E' . $row, $todo->status);
            $sheet->setCellValue('F' . $row, $todo->priority);
            
            $totalTimeTracked += $todo->time_tracked;
            $row++;
        }

        // Add summary row
        $summaryRow = $row + 1;
        $sheet->setCellValue('A' . $summaryRow, 'SUMMARY');
        $sheet->setCellValue('B' . $summaryRow, 'Total Todos: ' . $todos->count());
        $sheet->setCellValue('D' . $summaryRow, 'Total Time: ' . $totalTimeTracked);

        // Style summary row
        $summaryStyle = [
            'font' => [
                'bold' => true,
                'size' => 11,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F0F0F0'],
            ],
        ];
        $sheet->getStyle('A' . $summaryRow . ':F' . $summaryRow)->applyFromArray($summaryStyle);

        // Auto-size columns
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Generate file
        $filename = 'todos_report_' . date('Y-m-d_His') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        
        // Save to temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'excel');
        $writer->save($tempFile);

        // Return download response
        return response()->download($tempFile, $filename)->deleteFileAfterSend(true);
    }

    /**
     * Get all todos (JSON response)
     */
    public function index(Request $request)
    {
        $query = Todo::query();

        // Apply same filters as exportExcel
        if ($request->has('title')) {
            $query->where('title', 'like', '%' . $request->title . '%');
        }

        if ($request->has('assignee')) {
            $assignees = explode(',', $request->assignee);
            $query->whereIn('assignee', $assignees);
        }

        if ($request->has('start') && $request->has('end')) {
            $query->whereBetween('due_date', [$request->start, $request->end]);
        }

        if ($request->has('min') && $request->has('max')) {
            $query->whereBetween('time_tracked', [$request->min, $request->max]);
        }

        if ($request->has('status')) {
            $statuses = explode(',', $request->status);
            $query->whereIn('status', $statuses);
        }

        if ($request->has('priority')) {
            $priorities = explode(',', $request->priority);
            $query->whereIn('priority', $priorities);
        }

        $todos = $query->get();

        return response()->json([
            'success' => true,
            'total' => $todos->count(),
            'total_time_tracked' => $todos->sum('time_tracked'),
            'data' => $todos
        ], 200);
    }
}
