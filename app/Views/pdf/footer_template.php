<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: 'Rubik', 'Assistant', 'Arial', sans-serif;
            font-size: 9pt;
            direction: ltr;
        }

        .pdf-footer {
            width: 100%;
            padding: 8px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid #E0E0E0;
            color: #757575;
            background: #FFFFFF;
        }

        .footer-left {
            text-align: left;
        }

        .footer-center {
            text-align: center;
            flex: 1;
            font-weight: 500;
            color: #5e5e5e;
        }

        .footer-right {
            text-align: right;
        }

        .page-number {
            font-weight: 600;
            color: #212121;
        }
    </style>
</head>

<body>
    <div class="pdf-footer">
        <div class="footer-right">
            <span class="page-number">Page <span class="pageNumber"></span> of <span class="totalPages"></span></span>
        </div>

        <div class="footer-center">
            Produced by inspectoAI - Report Management System
        </div>

        <div class="footer-left">
        </div>
    </div>
</body>

</html>