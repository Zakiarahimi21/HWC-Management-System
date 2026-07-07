<?php
class EmailService {
    private $fromEmail = 'noreply@hwc.auw.edu';
    private $fromName = 'AUW Health & Wellness Center';

    public function sendAppointmentNotification($toEmail, $toName, $subject, $message) {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $this->fromName . ' <' . $this->fromEmail . '>',
            'Reply-To: ' . $this->fromEmail,
            'X-Mailer: PHP/' . phpversion()
        ];

        $htmlMessage = $this->getHtmlTemplate($subject, $message, $toName);

        return mail($toEmail, $subject, $htmlMessage, implode("\r\n", $headers));
    }

    private function getHtmlTemplate($subject, $message, $recipientName) {
        return '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>' . htmlspecialchars($subject) . '</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f4f4f4; }
                .container { max-width: 600px; margin: 0 auto; background-color: #ffffff; padding: 20px; border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
                .header { background: linear-gradient(135deg, #0B3B3F 0%, #1E6A6F 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; text-align: center; }
                .content { padding: 20px; }
                .footer { background-color: #f8f9fa; padding: 15px; border-radius: 0 0 10px 10px; text-align: center; font-size: 12px; color: #666; }
                .btn { display: inline-block; padding: 10px 20px; background-color: #1E6A6F; color: white; text-decoration: none; border-radius: 5px; margin: 10px 0; }
                .btn:hover { background-color: #0B3B3F; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>AUW Health & Wellness Center</h1>
                    <p>Appointment Notification</p>
                </div>
                <div class="content">
                    <p>Dear ' . htmlspecialchars($recipientName) . ',</p>
                    ' . $message . '
                    <p>If you have any questions, please contact us at the Health & Wellness Center.</p>
                    <p>Best regards,<br>AUW Health & Wellness Center Team</p>
                </div>
                <div class="footer">
                    <p>This is an automated message. Please do not reply to this email.</p>
                    <p>&copy; 2024 AUW Health & Wellness Center. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>';
    }
}
?>