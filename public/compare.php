<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/SheetNormalizer.php';

requireLogin();
$db = getDB();
$user = currentUser();

function sheetCategory(string $sheetName): string {
    $name = trim($sheetName);
    if (preg_match('/^([a-z]+)/i', $name, $m)) {
        $category = strtolower($m[1]);
        return ucfirst($category);
    }
    return $name;
}

function sheetSegment(string $sheetName): string {
    $name = trim($sheetName);
    $category = sheetCategory($name);
    $segment = trim(preg_replace('/^' . preg_quote($category, '/') . '\s*/i', '', $name));
    return $segment !== '' ? $segment : '-';
}

function median(array $values): ?float {
    $count = count($values);
    if ($count === 0) return null;

    sort($values, SORT_NUMERIC);
    $middle = intdiv($count, 2);

    if ($count % 2) {
        return (float)$values[$middle];
    }

    return ((float)$values[$middle - 1] + (float)$values[$middle]) / 2;
}

function money(?float $value): string {
    return $value === null ? '-' : '$' . number_format($value, 2);
}

function percent(?float $value): string {
    if ($value === null) return '-';
    return ($value > 0 ? '+' : '') . number_format($value, 1) . '%';
}

function comparisonClass(?float $value): string {
    if ($value === null || abs($value) < 0.01) return 'diff-eq';
    return $value > 0 ? 'diff-up' : 'diff-down';
}

function sortCompareRows(array $rows, string $baselineSite): array {
    usort($rows, function ($a, $b) use ($baselineSite) {
        if ($a['competitor'] === $baselineSite) return -1;
        if ($b['competitor'] === $baselineSite) return 1;
        return strcasecmp($a['competitor'], $b['competitor']);
    });

    return $rows;
}

function productCompareUrl(int $clientId, string $sheet, int $baseUploadId, int $competitorUploadId, string $date): string {
    return BASE_URL . '/product_compare.php?' . http_build_query([
        'client_id' => $clientId,
        'sheet' => $sheet,
        'base_upload_id' => $baseUploadId,
        'competitor_upload_id' => $competitorUploadId,
        'date' => $date,
    ]);
}

function compareUrl(array $params): string {
    $query = http_build_query(array_filter($params, fn($value) => $value !== null && $value !== ''));
    return BASE_URL . '/compare.php' . ($query !== '' ? '?' . $query : '');
}

function xlsxWorksheetTitle(string $title, array &$usedTitles): string {
    $base = trim((string)preg_replace('/[\\\\\\/\\?\\*\\:\\[\\]]+/', ' ', $title));
    $base = preg_replace('/\s+/', ' ', $base);
    $base = trim($base, "'");
    $base = $base !== '' ? $base : 'Sheet';
    $base = substr($base, 0, 31);
    $candidate = $base;
    $counter = 2;

    while (isset($usedTitles[strtolower($candidate)])) {
        $suffix = ' ' . $counter++;
        $candidate = substr($base, 0, 31 - strlen($suffix)) . $suffix;
    }

    $usedTitles[strtolower($candidate)] = true;
    return $candidate;
}

function setNullableNumber(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $worksheet, string $cell, ?float $value): void {
    if ($value === null) {
        $worksheet->setCellValue($cell, '-');
        return;
    }

    $worksheet->setCellValue($cell, $value);
}

function exportMarketCompareXlsx(array $summary, array $sheets, array $client, int $clientId, string $selectedDate, string $baselineSite): void {
    if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
        throw new RuntimeException('PhpSpreadsheet is not installed.');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getProperties()
        ->setCreator(APP_NAME)
        ->setTitle('Market Compare - ' . $client['name'])
        ->setSubject('Market Compare Export')
        ->setDescription('Market comparison workbook with one worksheet per category tab.');

    $usedTitles = [];
    $headers = [
        'Category',
        'Segment',
        'Competitor',
        'Item Count',
        'Median Price',
        'Average Price',
        'Lowest Price',
        'Highest Price',
        $baselineSite . ' Variance',
        'Products',
    ];

    foreach ($sheets as $index => $sheetName) {
        $worksheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet($index);
        $worksheet->setTitle(xlsxWorksheetTitle($sheetName, $usedTitles));
        $worksheet->setCellValue('A1', 'Market Compare - ' . $sheetName);
        $worksheet->mergeCells('A1:J1');
        $worksheet->setCellValue('A2', 'Client');
        $worksheet->setCellValue('B2', $client['name']);
        $worksheet->setCellValue('D2', 'Date Scope');
        $worksheet->setCellValue('E2', $selectedDate !== '' ? $selectedDate : 'Latest per site');
        $worksheet->setCellValue('G2', 'Baseline');
        $worksheet->setCellValue('H2', $baselineSite);
        $worksheet->setCellValue('I2', 'Exported');
        $worksheet->setCellValue('J2', date('Y-m-d H:i'));
        $worksheet->fromArray($headers, null, 'A4');

        $rows = sortCompareRows(array_values($summary[$sheetName]), $baselineSite);
        $baseUploadId = (int)($summary[$sheetName][$baselineSite]['upload_id'] ?? 0);
        $rowNumber = 5;

        foreach ($rows as $row) {
            $worksheet->setCellValue('A' . $rowNumber, $row['category']);
            $worksheet->setCellValue('B' . $rowNumber, $row['segment']);
            $worksheet->setCellValue('C' . $rowNumber, $row['competitor'] . ($row['is_baseline'] ? ' (Baseline)' : ''));
            $worksheet->setCellValue('D' . $rowNumber, (int)$row['item_count']);
            setNullableNumber($worksheet, 'E' . $rowNumber, $row['median_price']);
            setNullableNumber($worksheet, 'F' . $rowNumber, $row['average_price']);
            setNullableNumber($worksheet, 'G' . $rowNumber, $row['lowest_price']);
            setNullableNumber($worksheet, 'H' . $rowNumber, $row['highest_price']);

            if ($row['is_baseline'] || $row['variance'] === null) {
                $worksheet->setCellValue('I' . $rowNumber, '-');
            } else {
                $worksheet->setCellValue('I' . $rowNumber, ((float)$row['variance']) / 100);
            }

            if (!$row['is_baseline'] && $baseUploadId && !empty($row['upload_id'])) {
                $link = productCompareUrl($clientId, $sheetName, $baseUploadId, (int)$row['upload_id'], $selectedDate);
                $worksheet->setCellValue('J' . $rowNumber, 'Compare');
                $worksheet->getCell('J' . $rowNumber)->getHyperlink()->setUrl($link);
                $worksheet->getStyle('J' . $rowNumber)->getFont()->getColor()->setRGB('0563C1');
                $worksheet->getStyle('J' . $rowNumber)->getFont()->setUnderline(true);
            } else {
                $worksheet->setCellValue('J' . $rowNumber, '-');
            }

            if ($row['is_baseline']) {
                $worksheet->getStyle('A' . $rowNumber . ':J' . $rowNumber)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('E8F5E9');
            } elseif (!empty($row['is_count_higher'])) {
                $worksheet->getStyle('A' . $rowNumber . ':J' . $rowNumber)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('FFF8E1');
            }

            $rowNumber++;
        }

        $lastRow = max(4, $rowNumber - 1);
        $worksheet->freezePane('A5');
        $worksheet->setAutoFilter('A4:J' . $lastRow);
        $worksheet->getStyle('A1:J1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A2:J2')->getFont()->setSize(10);
        $worksheet->getStyle('A2:J2')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $worksheet->getStyle('A4:J4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1F7A3E'],
            ],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $worksheet->getStyle('A4:J' . $lastRow)->getBorders()->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
            ->getColor()->setRGB('D7DEE8');
        $worksheet->getStyle('D5:D' . $lastRow)->getNumberFormat()->setFormatCode('0');
        $worksheet->getStyle('E5:H' . $lastRow)->getNumberFormat()->setFormatCode('$#,##0.00');
        $worksheet->getStyle('I5:I' . $lastRow)->getNumberFormat()->setFormatCode('+0.0%;-0.0%;0.0%');
        $worksheet->getStyle('A4:J' . $lastRow)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);

        $columnWidths = [
            'A' => 16, 'B' => 24, 'C' => 30, 'D' => 12, 'E' => 14,
            'F' => 14, 'G' => 14, 'H' => 14, 'I' => 20, 'J' => 14,
        ];
        foreach ($columnWidths as $column => $width) {
            $worksheet->getColumnDimension($column)->setWidth($width);
        }
    }

    $spreadsheet->setActiveSheetIndex(0);
    $filename = 'market-compare-' . slugify($client['name']) . '-' . ($selectedDate !== '' ? $selectedDate : 'latest') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    $spreadsheet->disconnectWorksheets();
    exit;
}

function clipReportText(?string $text, int $limit = 180): string {
    $text = trim((string)$text);
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_strlen') && mb_strlen($text) > $limit) {
        return mb_substr($text, 0, $limit - 3) . '...';
    }

    return strlen($text) > $limit ? substr($text, 0, $limit - 3) . '...' : $text;
}

function openAiApiKey(): string {
    $key = getenv('OPENAI_API_KEY');
    if (!$key && isset($_ENV['OPENAI_API_KEY'])) {
        $key = $_ENV['OPENAI_API_KEY'];
    }
    if (!$key && isset($_SERVER['OPENAI_API_KEY'])) {
        $key = $_SERVER['OPENAI_API_KEY'];
    }
    if (!$key && defined('OPENAI_API_KEY')) {
        $key = OPENAI_API_KEY;
    }

    return trim((string)$key);
}

function openAiReportModel(): string {
    $model = getenv('OPENAI_REPORT_MODEL');
    if (!$model && isset($_ENV['OPENAI_REPORT_MODEL'])) {
        $model = $_ENV['OPENAI_REPORT_MODEL'];
    }
    if (!$model && isset($_SERVER['OPENAI_REPORT_MODEL'])) {
        $model = $_SERVER['OPENAI_REPORT_MODEL'];
    }

    return trim((string)($model ?: 'gpt-5.4-mini'));
}

function extractOpenAiText(array $response): string {
    if (isset($response['output_text']) && is_string($response['output_text'])) {
        return trim($response['output_text']);
    }

    $parts = [];
    foreach (($response['output'] ?? []) as $item) {
        foreach (($item['content'] ?? []) as $content) {
            if (($content['type'] ?? '') === 'output_text' && isset($content['text'])) {
                $parts[] = $content['text'];
            }
        }
    }

    return trim(implode("\n", $parts));
}

function cleanGeneratedHtml(string $html): string {
    $html = trim($html);
    $html = preg_replace('/^```html\s*/i', '', $html);
    $html = preg_replace('/^```\s*/', '', $html);
    $html = preg_replace('/\s*```$/', '', (string)$html);
    $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', (string)$html);
    $html = trim((string)$html);

    if (stripos($html, '<html') === false) {
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Market Compare HTML Report</title></head><body>' . $html . '</body></html>';
    } elseif (stripos($html, '<!doctype') !== 0) {
        $html = "<!doctype html>\n" . $html;
    }

    return $html;
}

function collectReportProductSignals(PDO $db, array $uploads): array {
    if (!$uploads) return [];

    $uploadIds = array_map(fn($u) => (int)$u['id'], $uploads);
    $placeholders = implode(',', array_fill(0, count($uploadIds), '?'));
    $signals = [];

    $stmt = $db->prepare("
        SELECT
            upload_id,
            sheet_name,
            COUNT(*) AS item_count,
            AVG(price) AS average_price,
            MIN(price) AS lowest_price,
            MAX(price) AS highest_price,
            SUM(CASE WHEN
                COALESCE(NULLIF(TRIM(discount), ''), NULLIF(TRIM(badge), ''), NULLIF(TRIM(special_offer), '')) IS NOT NULL
                THEN 1 ELSE 0 END
            ) AS promotion_count
        FROM products
        WHERE upload_id IN ({$placeholders})
        GROUP BY upload_id, sheet_name
    ");
    $stmt->execute($uploadIds);

    foreach ($stmt->fetchAll() as $row) {
        $uploadId = (int)$row['upload_id'];
        $sheet = SheetNormalizer::canonicalize($row['sheet_name']);
        $signals[$uploadId][$sheet] = [
            'item_count' => (int)$row['item_count'],
            'average_price' => $row['average_price'] !== null ? round((float)$row['average_price'], 2) : null,
            'lowest_price' => $row['lowest_price'] !== null ? round((float)$row['lowest_price'], 2) : null,
            'highest_price' => $row['highest_price'] !== null ? round((float)$row['highest_price'], 2) : null,
            'promotion_count' => (int)$row['promotion_count'],
            'sample_promotions' => [],
        ];
    }

    $promoStmt = $db->prepare("
        SELECT upload_id, sheet_name, discount, badge, special_offer
        FROM products
        WHERE upload_id IN ({$placeholders})
          AND COALESCE(NULLIF(TRIM(discount), ''), NULLIF(TRIM(badge), ''), NULLIF(TRIM(special_offer), '')) IS NOT NULL
        ORDER BY upload_id, sheet_name, row_order
    ");
    $promoStmt->execute($uploadIds);

    foreach ($promoStmt->fetchAll() as $row) {
        $uploadId = (int)$row['upload_id'];
        $sheet = SheetNormalizer::canonicalize($row['sheet_name']);
        if (!isset($signals[$uploadId][$sheet]) || count($signals[$uploadId][$sheet]['sample_promotions']) >= 8) {
            continue;
        }

        $parts = [];
        foreach (['discount' => 'Discount', 'badge' => 'Badge', 'special_offer' => 'Offer'] as $field => $label) {
            $value = clipReportText($row[$field] ?? '');
            if ($value !== '') {
                $parts[] = $label . ': ' . $value;
            }
        }

        $sample = implode('; ', $parts);
        if ($sample !== '' && !in_array($sample, $signals[$uploadId][$sheet]['sample_promotions'], true)) {
            $signals[$uploadId][$sheet]['sample_promotions'][] = $sample;
        }
    }

    return $signals;
}

function buildHtmlReportDataset(PDO $db, array $summary, array $sheets, array $uploads, array $client, string $selectedDate, string $baselineSite): array {
    $uploadMeta = [];
    foreach ($uploads as $upload) {
        $uploadMeta[(int)$upload['id']] = [
            'upload_id' => (int)$upload['id'],
            'competitor' => $upload['competitor_name'],
            'upload_date' => $upload['upload_date'],
            'original_filename' => $upload['original_filename'] ?? null,
        ];
    }

    $productSignals = collectReportProductSignals($db, $uploads);
    $tabs = [];

    foreach ($sheets as $sheet) {
        $baselineMedian = $summary[$sheet][$baselineSite]['median_price'] ?? null;
        $rows = [];

        foreach (sortCompareRows(array_values($summary[$sheet]), $baselineSite) as $row) {
            $uploadId = (int)($row['upload_id'] ?? 0);
            $competitorVsBaseline = null;
            if (!$row['is_baseline'] && $baselineMedian !== null && $baselineMedian > 0 && $row['median_price'] !== null) {
                $competitorVsBaseline = (((float)$row['median_price'] - (float)$baselineMedian) / (float)$baselineMedian) * 100;
            }

            $rows[] = [
                'competitor' => $row['competitor'],
                'is_baseline' => (bool)$row['is_baseline'],
                'has_more_items_than_baseline' => (bool)($row['is_count_higher'] ?? false),
                'upload_id' => $uploadId,
                'item_count' => (int)$row['item_count'],
                'median_price' => $row['median_price'] !== null ? round((float)$row['median_price'], 2) : null,
                'average_price' => $row['average_price'] !== null ? round((float)$row['average_price'], 2) : null,
                'lowest_price' => $row['lowest_price'] !== null ? round((float)$row['lowest_price'], 2) : null,
                'highest_price' => $row['highest_price'] !== null ? round((float)$row['highest_price'], 2) : null,
                'gynsyng_variance_percent' => $row['variance'] !== null ? round((float)$row['variance'], 1) : null,
                'competitor_vs_baseline_median_percent' => $competitorVsBaseline !== null ? round($competitorVsBaseline, 1) : null,
                'promotion_signals' => $productSignals[$uploadId][$sheet] ?? null,
            ];
        }

        $tabs[] = [
            'sheet_name' => $sheet,
            'category' => sheetCategory($sheet),
            'segment' => sheetSegment($sheet),
            'rows' => $rows,
        ];
    }

    return [
        'brand' => [
            'name' => 'DoBetter',
            'logo_url' => 'https://comparison.dobetterinc.com/public/assets/logo-do-better.svg',
            'font_stack' => 'Arial, Helvetica, sans-serif',
            'colors' => [
                'ink' => '#17202A',
                'muted' => '#64748B',
                'background' => '#F6F8FB',
                'card' => '#FFFFFF',
                'green' => '#22C55E',
                'green_dark' => '#15803D',
                'blue' => '#2563EB',
                'amber' => '#F59E0B',
                'red' => '#DC2626',
                'border' => '#DDE5EF',
            ],
        ],
        'client' => $client['name'],
        'baseline_site' => $baselineSite,
        'date_scope' => $selectedDate !== '' ? $selectedDate : 'Latest upload for each site',
        'generated_at' => date('Y-m-d H:i:s'),
        'uploads' => array_values($uploadMeta),
        'data_notes' => [
            'Each HTML report section should map to the same category tabs shown on the compare page.',
            'Positive gynsyng_variance_percent means Gynsyng median price is higher than that competitor for the category.',
            'Negative competitor_vs_baseline_median_percent means the competitor median is cheaper than Gynsyng.',
            'Average basket value, delivery fees, and loyalty program details are not stored in this dataset; call these out as data gaps and recommend how to collect or use them.',
        ],
        'tabs' => $tabs,
    ];
}

function buildHtmlReportPrompt(array $dataset): string {
    $json = json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return <<<PROMPT
Create a standalone executive-ready HTML report from the competitor pricing data below.

Output rules:
- Return only one complete HTML document. Do not use Markdown fences.
- Use inline CSS in the document. Do not use JavaScript, external CSS, external fonts, or external libraries.
- The only external image allowed is the DoBetter logo from brand.logo_url. Add that logo in the top report header every time.
- Do not create, mention, or promise PDF, Google Drive, PowerPoint, or any other generated file. This action produces only an HTML report.
- Use the real data provided. Do not invent delivery fees, loyalty program details, or average basket value. If unavailable, mark it as a clear data gap and give a practical recommendation.
- Add your own strategy suggestions based on the numbers, category gaps, item-count differences, promotion signals, and pricing position.
- Keep the report easy for a client to understand. Use plain language, short explanations, and clear "what to do next" guidance.
- Do not include phrases like "client-ready" or "executive-ready" in the visible report body.

Required visual style, same every time:
- Use this font stack exactly: Arial, Helvetica, sans-serif.
- Use a light business report theme: page background #F6F8FB, cards #FFFFFF, text #17202A, muted text #64748B, border #DDE5EF.
- Use DoBetter green #22C55E as the primary accent, #15803D for strong positive labels, #2563EB for informational labels, #F59E0B for watch items, and #DC2626 for urgent risks.
- Build a polished visual layout, not a plain text document: logo header, hero summary band, KPI cards, section cards, comparison tables, simple CSS bar charts, colored status chips, callout boxes, and checklist rows.
- Use consistent spacing, 8px card radius, subtle borders, readable font sizes, and print-friendly styling.
- Add a footer with "Prepared by DoBetter" and the generated date.

Objective:
Complete a comprehensive competitor pricing analysis and develop executive-ready reporting materials with actionable recommendations for Q3 and Q4 strategy.

Required report sections:
1. Executive Summary
   - Key findings
   - Areas where Gynsyng leads
   - Areas where competitors lead
   - Pricing opportunities
   - Promotional opportunities
   - Recommended actions
   - Include 4 to 6 KPI cards at the top with the most important numbers from the dataset.
2. Pricing Comparison Workbook Summary
   - Comparison against Gynsyng, local competitors, delivery competitors, and market leaders when the data supports those labels
   - Product categories
   - Average basket value data gap or proxy note
   - Pricing positioning
   - Promotions
   - Delivery fee data gap
   - Loyalty program data gap
   - Competitive strengths and weaknesses
   - Include a visual category table and a simple CSS bar chart for pricing position by category.
3. Strategic Competitive Analysis
   - Categories consistently undercut by competitors
   - Categories where Gynsyng offers stronger value
   - Bundle opportunities vs direct discounting
   - Margin-preserving value improvements
   - For each category insight, include "What it means" and "Recommended move".
4. Strategic Recommendations
   - Everyday pricing strategy
   - Promotional pricing strategy
   - Loyalty program positioning
   - Delivery pricing strategy
   - Competitive positioning strategy
   - Add actionable tips for each strategy. Tips must be specific and tied to observed category or competitor data where possible.
5. Client Presentation Materials
   - Pricing comparison charts using HTML/CSS tables or bars
   - Visual summaries
   - Category-level insights
   - Quick Wins vs Long-Term Opportunities
   - Price vs Value Competition Recommendations
   - Final Recommended Next Steps
6. Next-Step Checklist
   - Add a clear checklist titled "What To Do Next".
   - Include 8 to 12 checklist items grouped as Immediate, Q3, and Q4.
   - Each checklist item must include Action, Why it matters, Owner placeholder, Due date placeholder, and Priority.

Required HTML structure:
- Header with DoBetter logo, report title, client name, date scope, and generated date.
- "At a Glance" section with KPI cards.
- "Main Takeaways" section with 3 positive opportunities and 3 risk/watch items.
- "Category Insights" section with one card or row per important category.
- "Recommended Pricing Actions" section with an action table.
- "Promotion And Bundle Opportunities" section with clear tips.
- "Quick Wins vs Long-Term Opportunities" two-column section.
- "What To Do Next" checklist section.
- "Data Gaps To Close" section for delivery fees, loyalty program, and basket value if absent.
- Approval flow callout at the end.

Make the report polished, visual, clear, and actionable for a cannabis retail executive audience. Include Q3 and Q4 action tables with owners/timing placeholders. Use concise, confident business language.

Data:
{$json}
PROMPT;
}

function generateHtmlReportWithOpenAi(string $prompt): string {
    $apiKey = openAiApiKey();
    if ($apiKey === '') {
        throw new RuntimeException('OPENAI_API_KEY is missing. Add it to the web server environment before creating AI reports.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required to call the OpenAI API.');
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(240);
    }

    $payload = [
        'model' => openAiReportModel(),
        'instructions' => 'You are a senior cannabis retail pricing strategist and executive reporting analyst. Generate accurate, polished, standalone HTML only.',
        'input' => $prompt,
        'max_output_tokens' => 12000,
        'store' => false,
        'text' => [
            'format' => [
                'type' => 'text',
            ],
        ],
    ];

    $jsonPayload = json_encode($payload);
    if ($jsonPayload === false) {
        throw new RuntimeException('Unable to encode report data for OpenAI: ' . json_last_error_msg());
    }

    $ch = curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 220,
    ]);

    $body = curl_exec($ch);
    if ($body === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('OpenAI request failed: ' . $error);
    }

    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = json_decode($body, true);
    if ($status < 200 || $status >= 300) {
        $message = $decoded['error']['message'] ?? clipReportText($body, 300);
        throw new RuntimeException('OpenAI API error (' . $status . '): ' . $message);
    }
    if (!is_array($decoded)) {
        throw new RuntimeException('OpenAI returned an invalid JSON response.');
    }

    $html = extractOpenAiText($decoded);
    if ($html === '') {
        throw new RuntimeException('OpenAI did not return report content.');
    }

    return cleanGeneratedHtml($html);
}

function exportAiHtmlReport(PDO $db, array $summary, array $sheets, array $uploads, array $client, string $selectedDate, string $baselineSite): void {
    $dataset = buildHtmlReportDataset($db, $summary, $sheets, $uploads, $client, $selectedDate, $baselineSite);
    $prompt = buildHtmlReportPrompt($dataset);
    $html = generateHtmlReportWithOpenAi($prompt);
    $filename = 'market-compare-report-' . slugify($client['name']) . '-' . ($selectedDate !== '' ? $selectedDate : 'latest') . '.html';

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');
    echo $html;
    exit;
}

function latestUploadsByCompetitor(PDO $db, int $clientId, string $date): array {
    if ($date !== '') {
        $stmt = $db->prepare("
            SELECT u.*, co.name AS competitor_name
            FROM uploads u
            JOIN competitors co ON co.id = u.competitor_id
            WHERE u.client_id = ? AND u.upload_date = ? AND u.status = 'done'
            ORDER BY FIELD(LOWER(co.name), 'gynsyng') DESC, co.name, u.created_at DESC
        ");
        $stmt->execute([$clientId, $date]);
        return $stmt->fetchAll();
    }

    $stmt = $db->prepare("
        SELECT u.*, co.name AS competitor_name
        FROM uploads u
        JOIN competitors co ON co.id = u.competitor_id
        JOIN (
            SELECT u2.competitor_id, MAX(u2.created_at) AS latest_created
            FROM uploads u2
            WHERE u2.client_id = ? AND u2.status = 'done'
            GROUP BY u2.competitor_id
        ) latest ON latest.competitor_id = u.competitor_id AND latest.latest_created = u.created_at
        WHERE u.client_id = ? AND u.status = 'done'
        ORDER BY FIELD(LOWER(co.name), 'gynsyng') DESC, co.name
    ");

    $stmt->execute([$clientId, $clientId]);
    return $stmt->fetchAll();
}

function buildSummary(PDO $db, array $uploads): array {
    if (!$uploads) return [];

    $uploadIds = array_map(fn($u) => (int)$u['id'], $uploads);
    $placeholders = implode(',', array_fill(0, count($uploadIds), '?'));
    $uploadMap = [];
    foreach ($uploads as $upload) {
        $uploadMap[(int)$upload['id']] = $upload;
    }

    $stmt = $db->prepare("
        SELECT upload_id, sheet_name, price
        FROM products
        WHERE upload_id IN ({$placeholders}) AND price IS NOT NULL
        ORDER BY sheet_name
    ");
    $stmt->execute($uploadIds);

    $prices = [];
    $siteUploadChoice = [];
    foreach ($stmt->fetchAll() as $row) {
        $uploadId = (int)$row['upload_id'];
        $site = $uploadMap[$uploadId]['competitor_name'];
        $sheet = SheetNormalizer::canonicalize($row['sheet_name']);
        $prices[$sheet][$site][] = (float)$row['price'];
        if (
            !isset($siteUploadChoice[$sheet][$site]) ||
            strtotime((string)$uploadMap[$uploadId]['created_at']) > strtotime((string)$uploadMap[$siteUploadChoice[$sheet][$site]]['created_at'])
        ) {
            $siteUploadChoice[$sheet][$site] = $uploadId;
        }
    }

    $summary = [];
    foreach ($prices as $sheet => $sitePrices) {
        foreach ($sitePrices as $site => $values) {
            $count = count($values);
            $uploadId = isset($siteUploadChoice[$sheet][$site]) ? (int)$siteUploadChoice[$sheet][$site] : null;
            $summary[$sheet][$site] = [
                'upload_id' => $uploadId,
                'category' => sheetCategory($sheet),
                'segment' => sheetSegment($sheet),
                'competitor' => $site,
                'item_count' => $count,
                'median_price' => median($values),
                'average_price' => $count ? array_sum($values) / $count : null,
                'lowest_price' => $count ? min($values) : null,
                'highest_price' => $count ? max($values) : null,
                'variance' => null,
                'is_baseline' => false,
            ];
        }
    }

    return $summary;
}

$clients = [];
if (isAdmin()) {
    $clients = $db->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();
    $clientId = (int)($_GET['client_id'] ?? ($clients[0]['id'] ?? 0));
} else {
    $clientId = (int)$user['client_id'];
}

$clientStmt = $db->prepare("SELECT id, name FROM clients WHERE id = ?");
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch();

if (!$client) {
    setFlash('error', 'Client not found.');
    header('Location: ' . (isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/client/dashboard.php'));
    exit;
}

if (!isAdmin() && (int)$client['id'] !== (int)$user['client_id']) {
    setFlash('error', 'Access denied.');
    header('Location: ' . BASE_URL . '/client/dashboard.php');
    exit;
}

$dateStmt = $db->prepare("SELECT DISTINCT upload_date FROM uploads WHERE client_id = ? AND status = 'done' ORDER BY upload_date DESC");
$dateStmt->execute([$clientId]);
$dates = $dateStmt->fetchAll(PDO::FETCH_COLUMN);

$selectedDate = trim($_GET['date'] ?? '');
$uploads = latestUploadsByCompetitor($db, $clientId, $selectedDate);
$summary = buildSummary($db, $uploads);

$availableSites = array_values(array_unique(array_map(fn($u) => $u['competitor_name'], $uploads)));
$baselineSite = $client['name'];
if (!in_array($baselineSite, $availableSites, true) && $availableSites) {
    $baselineSite = $availableSites[0];
}

foreach ($summary as $sheet => $rows) {
    $baselineMedian = $rows[$baselineSite]['median_price'] ?? null;
    $baselineCount = (int)($rows[$baselineSite]['item_count'] ?? 0);
    foreach ($rows as $site => $row) {
        $summary[$sheet][$site]['is_baseline'] = $site === $baselineSite;
        $summary[$sheet][$site]['is_count_higher'] = $site !== $baselineSite && $baselineCount > 0 && (int)$row['item_count'] > $baselineCount;
        if ($site !== $baselineSite && $baselineMedian !== null && $row['median_price'] && (float)$row['median_price'] > 0) {
            $summary[$sheet][$site]['variance'] = (($baselineMedian - (float)$row['median_price']) / (float)$row['median_price']) * 100;
        }
    }
}

$sheetOrder = [
    'Flower 1g','Flower 3.5g','Flower 7g','Flower 14g','Flower 28g',
    'Preroll 1g','Preroll 2.5g',
    'Vapes Disposable 0.5g','Vapes Disposable 1g','Vapes Disposable 2g',
    'Vapes Non-disposable 0.5g','Vapes Non-disposable 1g','Vapes Non-disposable 2g',
    'Edible 10 pack gummies'
];
$sheets = array_keys($summary);
usort($sheets, function ($a, $b) use ($sheetOrder) {
    $ai = array_search($a, $sheetOrder, true);
    $bi = array_search($b, $sheetOrder, true);
    $ai = $ai === false ? 999 : $ai;
    $bi = $bi === false ? 999 : $bi;
    return $ai === $bi ? strcasecmp($a, $b) : $ai <=> $bi;
});

$compareParams = [];
if (isAdmin()) {
    $compareParams['client_id'] = $clientId;
}
if ($selectedDate !== '') {
    $compareParams['date'] = $selectedDate;
}
$comparePageUrl = compareUrl($compareParams);
$exportUrl = compareUrl(array_merge($compareParams, ['export' => 'xlsx']));
$htmlReportUrl = compareUrl(array_merge($compareParams, ['export' => 'html_report']));

if (($_GET['export'] ?? '') === 'xlsx') {
    if (!$uploads || !$sheets) {
        setFlash('error', 'No compare data is available to export for this selection.');
        header('Location: ' . $comparePageUrl);
        exit;
    }

    try {
        exportMarketCompareXlsx($summary, $sheets, $client, $clientId, $selectedDate, $baselineSite);
    } catch (Throwable $e) {
        setFlash('error', 'Unable to export XLSX: ' . $e->getMessage());
        header('Location: ' . $comparePageUrl);
        exit;
    }
}

if (($_GET['export'] ?? '') === 'html_report') {
    if (!$uploads || !$sheets) {
        setFlash('error', 'No compare data is available to report for this selection.');
        header('Location: ' . $comparePageUrl);
        exit;
    }

    try {
        exportAiHtmlReport($db, $summary, $sheets, $uploads, $client, $selectedDate, $baselineSite);
    } catch (Throwable $e) {
        setFlash('error', 'Unable to create HTML report: ' . $e->getMessage());
        header('Location: ' . $comparePageUrl);
        exit;
    }
}

renderHeader('Market Compare', 'compare');
?>

<div class="page-header flex-between">
  <div>
    <div class="page-title">Market Compare</div>
    <div class="page-subtitle">Compare uploaded sites by XLSX sheet category.</div>
  </div>
  <?php if ($uploads && $sheets): ?>
  <div class="flex gap-2">
    <a href="<?= e($exportUrl) ?>" class="btn btn-secondary">Export XLSX</a>
    <a href="<?= e($htmlReportUrl) ?>" class="btn btn-secondary" id="create-html-report-btn" data-report-url="<?= e($htmlReportUrl) ?>">Create HTML Report</a>
  </div>
  <?php endif; ?>
</div>

<?php if ($uploads && $sheets): ?>
<style>
  .report-loader-overlay {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(10, 13, 15, 0.86);
    backdrop-filter: blur(10px);
  }
  .report-loader-overlay.active { display: flex; }
  .report-loader-panel {
    width: min(520px, 100%);
    background: var(--surface);
    border: 1px solid var(--border2);
    border-radius: 16px;
    box-shadow: var(--shadow);
    padding: 28px;
    text-align: center;
  }
  .report-loader-spinner {
    width: 56px;
    height: 56px;
    margin: 0 auto 18px;
    border: 4px solid rgba(255, 255, 255, 0.12);
    border-top-color: var(--green);
    border-radius: 50%;
    animation: reportSpin 0.9s linear infinite;
  }
  .report-loader-title {
    font-family: var(--font-display);
    font-size: 22px;
    font-weight: 800;
    color: var(--text);
    line-height: 1.2;
  }
  .report-loader-copy {
    margin-top: 10px;
    color: var(--text2);
    font-size: 14px;
  }
  .report-loader-estimate {
    margin-top: 18px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
  }
  .report-loader-pill {
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--bg3);
    padding: 10px 12px;
  }
  .report-loader-label {
    color: var(--text3);
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 700;
  }
  .report-loader-value {
    margin-top: 3px;
    color: var(--text);
    font-family: var(--font-mono);
    font-size: 13px;
  }
  .report-loader-progress {
    height: 8px;
    margin-top: 20px;
    overflow: hidden;
    border-radius: 999px;
    background: var(--bg3);
  }
  .report-loader-progress span {
    display: block;
    width: 45%;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, transparent, var(--green), transparent);
    animation: reportProgress 1.4s ease-in-out infinite;
  }
  .report-loader-status {
    min-height: 18px;
    margin-top: 14px;
    color: var(--text2);
    font-size: 12px;
  }
  .report-loader-error {
    display: none;
    margin-top: 16px;
    color: var(--red);
    font-size: 13px;
  }
  .report-loader-close {
    display: none;
    margin: 18px auto 0;
  }
  @keyframes reportSpin {
    to { transform: rotate(360deg); }
  }
  @keyframes reportProgress {
    0% { transform: translateX(-120%); }
    100% { transform: translateX(240%); }
  }
  @media (max-width: 560px) {
    .report-loader-estimate { grid-template-columns: 1fr; }
  }
</style>

<div class="report-loader-overlay" id="report-loader-overlay" role="alertdialog" aria-modal="true" aria-labelledby="report-loader-title">
  <div class="report-loader-panel">
    <div class="report-loader-spinner" aria-hidden="true"></div>
    <div class="report-loader-title" id="report-loader-title">Report is generating</div>
    <div class="report-loader-copy">Do not close this tab. The HTML report will download automatically when it is ready.</div>
    <div class="report-loader-estimate">
      <div class="report-loader-pill">
        <div class="report-loader-label">Estimated Time</div>
        <div class="report-loader-value">1-3 minutes</div>
      </div>
      <div class="report-loader-pill">
        <div class="report-loader-label">Elapsed</div>
        <div class="report-loader-value" id="report-loader-elapsed">00:00</div>
      </div>
    </div>
    <div class="report-loader-progress"><span></span></div>
    <div class="report-loader-status" id="report-loader-status">Analyzing pricing tabs and building recommendations...</div>
    <div class="report-loader-error" id="report-loader-error"></div>
    <button type="button" class="btn btn-secondary report-loader-close" id="report-loader-close">Close</button>
  </div>
</div>
<?php endif; ?>

<?php if ($uploads && $sheets): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const reportBtn = document.getElementById('create-html-report-btn');
  const overlay = document.getElementById('report-loader-overlay');
  const elapsedEl = document.getElementById('report-loader-elapsed');
  const statusEl = document.getElementById('report-loader-status');
  const errorEl = document.getElementById('report-loader-error');
  const closeBtn = document.getElementById('report-loader-close');
  let timer = null;
  let startedAt = 0;

  if (!reportBtn || !overlay || !elapsedEl || !statusEl || !errorEl || !closeBtn) return;

  function formatElapsed(seconds) {
    const mins = Math.floor(seconds / 60).toString().padStart(2, '0');
    const secs = Math.floor(seconds % 60).toString().padStart(2, '0');
    return `${mins}:${secs}`;
  }

  function showLoader() {
    startedAt = Date.now();
    elapsedEl.textContent = '00:00';
    statusEl.textContent = 'Analyzing pricing tabs and building recommendations...';
    errorEl.style.display = 'none';
    errorEl.textContent = '';
    closeBtn.style.display = 'none';
    overlay.classList.add('active');
    document.body.style.overflow = 'hidden';
    reportBtn.setAttribute('aria-disabled', 'true');
    reportBtn.style.pointerEvents = 'none';
    timer = window.setInterval(function () {
      const elapsedSeconds = Math.floor((Date.now() - startedAt) / 1000);
      elapsedEl.textContent = formatElapsed(elapsedSeconds);
      if (elapsedSeconds >= 75) {
        statusEl.textContent = 'Finalizing layout, charts, action tips, and checklist...';
      } else if (elapsedSeconds >= 35) {
        statusEl.textContent = 'Writing the report and formatting the HTML file...';
      }
    }, 1000);
  }

  function hideLoader() {
    if (timer) window.clearInterval(timer);
    timer = null;
    overlay.classList.remove('active');
    document.body.style.overflow = '';
    reportBtn.removeAttribute('aria-disabled');
    reportBtn.style.pointerEvents = '';
  }

  function showError(message) {
    if (timer) window.clearInterval(timer);
    timer = null;
    statusEl.textContent = 'Report generation stopped.';
    errorEl.textContent = message || 'Unable to create the HTML report. Please try again.';
    errorEl.style.display = 'block';
    closeBtn.style.display = 'inline-flex';
    reportBtn.removeAttribute('aria-disabled');
    reportBtn.style.pointerEvents = '';
  }

  function filenameFromDisposition(disposition) {
    if (!disposition) return 'market-compare-report.html';
    const encoded = disposition.match(/filename\*=UTF-8''([^;]+)/i);
    if (encoded && encoded[1]) return decodeURIComponent(encoded[1].replace(/"/g, ''));
    const regular = disposition.match(/filename="?([^"]+)"?/i);
    return regular && regular[1] ? regular[1] : 'market-compare-report.html';
  }

  closeBtn.addEventListener('click', hideLoader);

  reportBtn.addEventListener('click', async function (event) {
    event.preventDefault();
    const url = reportBtn.dataset.reportUrl || reportBtn.href;
    showLoader();

    try {
      const response = await fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch' }
      });

      if (response.redirected && !response.url.includes('export=html_report')) {
        throw new Error('The server returned to the compare page. Please check the page message and try again.');
      }
      if (!response.ok) {
        throw new Error(`Server error ${response.status}. Please try again.`);
      }

      const blob = await response.blob();
      const disposition = response.headers.get('Content-Disposition') || '';
      const filename = filenameFromDisposition(disposition);
      const downloadUrl = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = downloadUrl;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(downloadUrl);

      statusEl.textContent = 'Report downloaded.';
      window.setTimeout(hideLoader, 900);
    } catch (error) {
      showError(error && error.message ? error.message : 'Unable to create the HTML report. Please try again.');
    }
  });
});
</script>
<?php endif; ?>

<div class="card mb-3">
  <form method="GET" class="grid-3 gap-3" style="align-items:end;">
    <?php if (isAdmin()): ?>
    <div class="form-group mb-0">
      <label class="form-label">Client</label>
      <select name="client_id" class="form-control" onchange="this.form.submit()">
        <?php foreach ($clients as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $clientId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>

    <div class="form-group mb-0">
      <label class="form-label">Data Date</label>
      <select name="date" class="form-control">
        <option value="">Latest upload for each site</option>
        <?php foreach ($dates as $date): ?>
        <option value="<?= e($date) ?>" <?= $selectedDate === $date ? 'selected' : '' ?>><?= e(date('M j, Y', strtotime($date))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group mb-0">
      <button class="btn btn-primary" type="submit">Show Compare</button>
    </div>
  </form>
</div>

<?php if (!$uploads): ?>
  <div class="empty-state">
    <div class="empty-state-text">No completed uploads found for this client/date.</div>
    <div class="empty-state-sub">Upload Gynsyng and competitor XLSX files, then return to this page.</div>
  </div>
<?php elseif (!$sheets): ?>
  <div class="empty-state">
    <div class="empty-state-text">No price data found in the selected uploads.</div>
  </div>
<?php else: ?>

<div class="card mb-3">
  <div class="grid-4">
    <div>
      <div class="form-label">Client</div>
      <div style="font-weight:700;"><?= e($client['name']) ?></div>
    </div>
    <div>
      <div class="form-label">Sites Included</div>
      <div class="mono"><?= count($uploads) ?></div>
    </div>
    <div>
      <div class="form-label">Date Scope</div>
      <div class="mono"><?= $selectedDate !== '' ? e($selectedDate) : 'Latest per site' ?></div>
    </div>
  </div>
</div>

<div data-tab-group="market" class="tabs-wrapper">
  <div class="tabs-scroll">
    <?php $first = true; foreach ($sheets as $sheet):
      $tabId = 'market-' . preg_replace('/[^a-z0-9]/', '', strtolower($sheet));
    ?>
    <button class="tab-btn <?= $first ? 'active' : '' ?>" data-tab="<?= e($tabId) ?>"><?= e($sheet) ?></button>
    <?php $first = false; endforeach; ?>
  </div>
</div>

<div data-tab-content="market">
<?php $first = true; foreach ($sheets as $sheet):
    $tabId = 'market-' . preg_replace('/[^a-z0-9]/', '', strtolower($sheet));
    $rows = sortCompareRows(array_values($summary[$sheet]), $baselineSite);
    $baseUploadId = (int)($summary[$sheet][$baselineSite]['upload_id'] ?? 0);
?>
  <div class="tab-panel <?= $first ? 'active' : '' ?>" data-panel="<?= e($tabId) ?>">
    <div class="table-toolbar">
      <div>
        <div style="font-weight:700;"><?= e(sheetCategory($sheet)) ?> <?= e(sheetSegment($sheet)) ?></div>
        <div class="text-muted" style="font-size:12px;"><?= count($rows) ?> sites compared</div>
      </div>
      <input class="table-search" type="text" placeholder="Search sites..." data-table="#table-<?= e($tabId) ?>" data-count="#count-<?= e($tabId) ?>">
      <span class="table-count" id="count-<?= e($tabId) ?>"><?= count($rows) ?> rows</span>
    </div>
    <div class="table-wrapper">
      <table id="table-<?= e($tabId) ?>" class="summary-table">
        <thead>
          <tr>
            <th>Category</th>
            <th>Segment</th>
            <th data-sort="competitor">Competitor</th>
            <th data-sort="count" data-type="num">Item Count</th>
            <th data-sort="median" data-type="num">Median Price</th>
            <th data-sort="avg" data-type="num">Average Price</th>
            <th data-sort="low" data-type="num">Lowest Price</th>
            <th data-sort="high" data-type="num">Highest Price</th>
            <th data-sort="variance" data-type="num"><?= e($baselineSite) ?> Variance</th>
            <th>Products</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
          <tr class="<?= $row['is_baseline'] ? 'baseline-row' : ($row['is_count_higher'] ? 'count-higher-row' : '') ?>">
            <td><?= e($row['category']) ?></td>
            <td><?= e($row['segment']) ?></td>
            <td data-col="competitor" style="font-weight:700;"><?= e($row['competitor']) ?><?= $row['is_baseline'] ? ' <span class="badge badge-blue">Baseline</span>' : '' ?></td>
            <td data-col="count" class="mono"><?= (int)$row['item_count'] ?></td>
            <td data-col="median" class="mono"><?= money($row['median_price']) ?></td>
            <td data-col="avg" class="mono"><?= money($row['average_price']) ?></td>
            <td data-col="low" class="mono"><?= money($row['lowest_price']) ?></td>
            <td data-col="high" class="mono"><?= money($row['highest_price']) ?></td>
            <td data-col="variance" class="mono <?= comparisonClass($row['variance']) ?>"><?= $row['is_baseline'] ? '-' : percent($row['variance']) ?></td>
            <td>
              <?php if (!$row['is_baseline'] && $baseUploadId && !empty($row['upload_id'])): ?>
              <a class="btn btn-secondary btn-sm" href="<?= e(productCompareUrl($clientId, $sheet, $baseUploadId, (int)$row['upload_id'], $selectedDate)) ?>">Compare</a>
              <?php else: ?>
              <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php $first = false; endforeach; ?>
</div>

<?php endif; ?>

<?php renderFooter(); ?>
