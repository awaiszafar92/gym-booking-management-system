<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PUCIT GYM Booking Confirmation</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f4f4f4;
            margin: 0;
            padding: 20px;
        }
        .slip-container {
            max-width: 600px;
            margin: 20px auto;
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .slip-header {
            background-color: #2c3e50;
            color: #fff;
            padding: 20px;
            text-align: center;
        }
        .slip-header h1 {
            margin: 0;
            font-size: 24px;
        }
        .slip-body {
            padding: 20px 30px;
        }
        .slip-body h2 {
            color: #2c3e50;
            border-bottom: 2px solid #ecf0f1;
            padding-bottom: 10px;
            margin-top: 0;
        }
        .detail-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #ecf0f1;
        }
        .detail-item:last-child {
            border-bottom: none;
        }
        .detail-item strong {
            color: #555;
        }
        .total-fee {
            font-size: 1.2em;
            font-weight: bold;
            color: #2c3e50;
        }
        .slip-footer {
            background-color: #f9f9f9;
            padding: 15px 30px;
            text-align: center;
            font-size: 0.9em;
            color: #777;
            border-top: 1px solid #eee;
        }
        @media print {
            body {
                background-color: #fff;
                padding: 0;
            }
            .slip-container {
                box-shadow: none;
                border: none;
                margin: 0;
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="slip-container">
        <div class="slip-header">
            <h1>Booking Confirmation</h1>
        </div>
        <div class="slip-body">
            <h2>PUCIT GYM</h2>

            <div class="detail-item"><strong><?php echo (isset($booking['payment_status_text']) && $booking['payment_status_text'] === 'To Pay') ? 'Generated On:' : 'Booking Date:'; ?></strong> <span><?php echo htmlspecialchars($booking['date']); ?></span></div>
            <div class="detail-item"><strong>Member:</strong> <span><?php echo htmlspecialchars($booking['member_name']); ?></span></div>
            <div class="detail-item"><strong>CNIC:</strong> <span><?php echo htmlspecialchars($booking['member_cnic']); ?></span></div>
            <div class="detail-item"><strong>Class:</strong> <span><?php echo htmlspecialchars($booking['class_name']); ?></span></div>
            <div class="detail-item"><strong>Class Date:</strong> <span><?php echo htmlspecialchars($booking['class_date']); ?></span></div>
            <div class="detail-item"><strong>Time Slot:</strong> <span><?php echo htmlspecialchars($booking['class_time']); ?></span></div>
            <div class="detail-item total-fee"><strong><?php echo isset($booking['payment_status_text']) ? htmlspecialchars($booking['payment_status_text']) : 'Fee Paid:'; ?></strong> <span>Rs. <?php echo number_format($booking['fee'], 2); ?></span></div>
        </div>
        <div class="slip-footer">
            <p>Thank you for your booking. Please show this confirmation at the reception.</p>
            <p><strong>Contact the admin for more info regarding billing.</strong></p>
            <button onclick="window.print()" style="margin: 10px 0; padding: 10px 20px; font-size: 16px; cursor: pointer; background-color: #3498db; color: white; border: none; border-radius: 5px;">Print or Save Slip</button>
            <p style="margin-top: 15px;">&copy; <?php echo date('Y'); ?> PUCIT GYM. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
