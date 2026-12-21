<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طلب انسحاب الطالب - {{ $record->student?->name ?? '#' . $record->id }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Cairo', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #eef2f6;
            color: #1f2937;
            margin: 0;
            padding: 20px 0 40px;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .print-toolbar {
            max-width: 210mm;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fff;
            padding: 10px 18px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }
        .print-toolbar button,
        .print-toolbar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
            border-radius: 8px;
            padding: 8px 18px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-print {
            background: #eb5b84;
            color: #fff;
        }
        .btn-back {
            background: #e2e8f0;
            color: #1e293b;
        }
        .pdf-page {
            width: 210mm;
            min-height: 277mm;
            background: #ffffff;
            margin: 0 auto 20px;
            padding: 14mm 16mm 12mm;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .page-break {
            page-break-after: always;
            break-after: page;
        }
        .logo-wrap {
            text-align: center;
            margin-bottom: 14px;
        }
        .logo-wrap img {
            height: 76px;
            object-fit: contain;
        }
        .pink-pill {
            background: #ec5d83;
            color: #ffffff;
            border-radius: 18px;
            padding: 12px 24px;
            text-align: center;
            max-width: 440px;
            margin: 0 auto 26px;
        }
        .pink-pill .ar {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .pink-pill .en {
            font-size: 16px;
            font-weight: 700;
        }
        .info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
            gap: 12px;
        }
        .info-label-ar {
            width: 115px;
            font-weight: 700;
            font-size: 13px;
            color: #1e293b;
            text-align: right;
            flex-shrink: 0;
        }
        .info-label-en {
            width: 135px;
            font-weight: 700;
            font-size: 13px;
            color: #1e293b;
            text-align: left;
            direction: ltr;
            flex-shrink: 0;
        }
        .info-value {
            flex: 1;
            text-align: center;
            font-size: 13.5px;
            font-weight: 600;
            color: #111827;
            border-bottom: 1px dashed #cbd5e1;
            padding-bottom: 4px;
            min-height: 24px;
        }
        .civil-id-boxes {
            display: inline-flex;
            direction: ltr;
            border: 1px solid #334155;
            background: #fff;
        }
        .civil-id-box {
            width: 22px;
            height: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12.5px;
            font-weight: 700;
            border-right: 1px solid #334155;
        }
        .civil-id-box:last-child {
            border-right: none;
        }
        .gray-box {
            background: #f3f4f6;
            border-radius: 10px;
            padding: 16px 20px;
            margin: 18px 0 22px;
            min-height: 115px;
        }
        .gray-box-header {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 18px;
            font-weight: 700;
            font-size: 14.5px;
            color: #1e293b;
            margin-bottom: 12px;
        }
        .gray-box-content {
            font-size: 12.5px;
            line-height: 1.9;
            color: #1f2937;
            text-align: center;
            white-space: pre-line;
            min-height: 62px;
            background-image: repeating-linear-gradient(
                to bottom,
                transparent,
                transparent 23px,
                #d1d5db 24px
            );
        }
        .guardian-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 14px 0 14px;
            font-size: 15px;
            font-weight: 700;
            color: #e25079;
        }
        .sig-img {
            max-height: 44px;
            max-width: 180px;
            object-fit: contain;
            vertical-align: middle;
        }
        .manager-section {
            margin-top: 28px;
        }
        .pdf-footer {
            text-align: center;
            padding-top: 14px;
        }
        .non-refundable {
            color: #e25079;
            font-weight: 700;
            font-size: 12.5px;
            line-height: 1.7;
        }
        .page-num {
            margin-top: 6px;
            font-size: 12px;
            font-weight: 700;
            color: #1f2937;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .print-toolbar {
                display: none !important;
            }
            .pdf-page {
                box-shadow: none;
                margin: 0;
                width: 100%;
                min-height: 270mm;
                padding: 4mm 4mm 2mm;
            }
        }
    </style>
</head>
<body>
    @php
        $branchName    = $record->branch?->name ?? '-';
        $studentName   = $record->student?->name ?? '-';
        $classroomName = $record->classroom?->name ?? '-';
        $parentName    = $record->parent?->name ?? '-';
        $mobileFull    = trim(($record->country_code ?? '') . ' ' . ($record->mobile ?? ''));
        $dateFormatted = $record->date ? $record->date->format('Y-m-d') : '-';
        $managerName   = $record->branch?->employee?->name ?? '';
        $civilDigits   = str_split(str_pad(preg_replace('/\s+/', '', (string) ($record->civil_id ?? '')), 12, ' '));
        $civilDigits   = array_slice($civilDigits, 0, 12);
    @endphp

    <!-- Top Print Toolbar -->
    <div class="print-toolbar">
        <a href="{{ route('academic.withdrawal-requests.index') }}" class="btn-back">
            ← {{ __('Back') }}
        </a>
        <button type="button" class="btn-print" onclick="window.print()">
            🖨️ {{ __('Print / Save as PDF') }}
        </button>
    </div>

    <!-- ===================== PAGE 1 ===================== -->
    <div class="pdf-page page-break">
        <div>
            <div class="logo-wrap">
                <img src="{{ asset('assets/img/illustrations/astro-logo.png') }}" alt="Astro Leaders Academy">
            </div>

            <div class="pink-pill">
                <div class="ar">طلـــــب إنسحـــــاب الطالـــــب</div>
                <div class="en">Student Withdrawal Request</div>
            </div>

            <!-- Student Info -->
            <div class="info-row">
                <div class="info-label-ar">الفـــــــــــــــــرع</div>
                <div class="info-value">{{ $branchName }}</div>
                <div class="info-label-en">Branch</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">اسم الطالـــــب</div>
                <div class="info-value">{{ $studentName }}</div>
                <div class="info-label-en">Name of student</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">الرقم المدنـــي</div>
                <div class="info-value" style="border-bottom: none;">
                    <div class="civil-id-boxes">
                        @foreach ($civilDigits as $digit)
                            <span class="civil-id-box">{{ $digit }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="info-label-en">Civil ID No.</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">الفصـــــــــــــل</div>
                <div class="info-value">{{ $classroomName }}</div>
                <div class="info-label-en">Class</div>
            </div>

            <!-- Reason for cancellation -->
            <div class="gray-box">
                <div class="gray-box-header">
                    <span>ســبــب الإلغــــــاء</span>
                    <span>Reason for cancellation</span>
                </div>
                <div class="gray-box-content">{{ $record->reason_for_cancellation ?: '' }}</div>
            </div>

            <!-- Guardian Information -->
            <div class="guardian-header">
                <span>معلومات ولي الأمر</span>
                <span dir="ltr">Guardian Information</span>
            </div>

            <div class="info-row">
                <div class="info-label-ar">اسم ولي الأمـر</div>
                <div class="info-value">{{ $parentName }}</div>
                <div class="info-label-en">Parent's Name</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">رقـــم الهاتــــف</div>
                <div class="info-value" dir="ltr">{{ $mobileFull ?: '-' }}</div>
                <div class="info-label-en">Mobile No.</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">توقيع ولي الأمر</div>
                <div class="info-value">
                    @if ($record->parent_signature_url)
                        <img src="{{ $record->parent_signature_url }}" alt="Parent Signature" class="sig-img">
                    @endif
                </div>
                <div class="info-label-en">Parent's Signature</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">التـــاريــــــــخ</div>
                <div class="info-value" dir="ltr">{{ $dateFormatted }}</div>
                <div class="info-label-en">Date</div>
            </div>

            <!-- Branch Manager -->
            <div class="manager-section">
                <div class="info-row">
                    <div class="info-label-ar">اسم مدير الفرع</div>
                    <div class="info-value">{{ $managerName }}</div>
                    <div class="info-label-en">Branch Manager Name</div>
                </div>

                <div class="info-row">
                    <div class="info-label-ar">توقيــــــــــــــع</div>
                    <div class="info-value">
                        @if ($record->manager_signature_url)
                            <img src="{{ $record->manager_signature_url }}" alt="Manager Signature" class="sig-img">
                        @endif
                    </div>
                    <div class="info-label-en">Signature</div>
                </div>
            </div>
        </div>

        <div class="pdf-footer">
            <div class="non-refundable">
                <div>ملاحظـة: رســــــوم التسجيـــــل غيـــر مســتــــــردة</div>
                <div dir="ltr">Note: Registration Fee is Not Refundable</div>
            </div>
            <div class="page-num" dir="ltr">Page 1</div>
        </div>
    </div>

    <!-- ===================== PAGE 2 ===================== -->
    <div class="pdf-page">
        <div>
            <div class="logo-wrap">
                <img src="{{ asset('assets/img/illustrations/astro-logo.png') }}" alt="Astro Leaders Academy">
            </div>

            <div class="pink-pill">
                <div class="ar">المستحقات المالية</div>
                <div class="en">Financial dues</div>
            </div>

            <!-- Student Info Repeated on Page 2 -->
            <div class="info-row">
                <div class="info-label-ar">الفـــــــــــــــــرع</div>
                <div class="info-value">{{ $branchName }}</div>
                <div class="info-label-en">Branch</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">اسم الطالـــــب</div>
                <div class="info-value">{{ $studentName }}</div>
                <div class="info-label-en">Name of student</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">الرقم المدنـــي</div>
                <div class="info-value" style="border-bottom: none;">
                    <div class="civil-id-boxes">
                        @foreach ($civilDigits as $digit)
                            <span class="civil-id-box">{{ $digit }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="info-label-en">Civil ID No.</div>
            </div>

            <div class="info-row">
                <div class="info-label-ar">الفصـــــــــــــل</div>
                <div class="info-value">{{ $classroomName }}</div>
                <div class="info-label-en">Class</div>
            </div>

            <!-- Parental Financial Obligations -->
            <div class="gray-box">
                <div class="gray-box-header">
                    <span>مطالبات ولي الأمر المالية</span>
                    <span>Parental Financial Obligations</span>
                </div>
                <div class="gray-box-content">{{ $record->parental_financial_obligations ?: '' }}</div>
            </div>

            <!-- Management Report -->
            <div class="gray-box">
                <div class="gray-box-header">
                    <span>تقــــرير إدارة الفــــــرع</span>
                    <span>Management Report</span>
                </div>
                <div class="gray-box-content">{{ $record->management_report ?: '' }}</div>
            </div>

            <!-- Branch Manager -->
            <div class="manager-section">
                <div class="info-row">
                    <div class="info-label-ar">اسم مدير الفرع</div>
                    <div class="info-value">{{ $managerName }}</div>
                    <div class="info-label-en">Branch Manager Name</div>
                </div>

                <div class="info-row">
                    <div class="info-label-ar">توقيــــــــــــــع</div>
                    <div class="info-value">
                        @if ($record->manager_signature_url)
                            <img src="{{ $record->manager_signature_url }}" alt="Manager Signature" class="sig-img">
                        @endif
                    </div>
                    <div class="info-label-en">Signature</div>
                </div>
            </div>
        </div>

        <div class="pdf-footer">
            <div class="non-refundable">
                <div>ملاحظـة: رســــــوم التسجيـــــل غيـــر مســتــــــردة</div>
                <div dir="ltr">Note: Registration Fee is Not Refundable</div>
            </div>
            <div class="page-num" dir="ltr">Page 2</div>
        </div>
    </div>
</body>
</html>
