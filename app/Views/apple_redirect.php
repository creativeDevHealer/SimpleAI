<!DOCTYPE html>
<html lang="he" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>מחבר אותך...</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .container {
            text-align: center;
            padding: 2rem;
        }

        .spinner {
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top: 3px solid white;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        .message {
            font-size: 1.2rem;
            margin-bottom: 1rem;
        }

        .fallback {
            margin-top: 2rem;
            font-size: 0.9rem;
        }

        .fallback a {
            color: white;
            text-decoration: underline;
            font-weight: bold;
            font-size: 1.1rem;
            display: inline-block;
            padding: 10px 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 8px;
            margin-top: 10px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="spinner"></div>
        <div class="message">מחבר אותך לאפליקציה...</div>
        <div class="fallback">
            <div>האפליקציה לא נפתחה?</div>
            <a href="#" id="manualLink">לחץ כאן לפתיחת האפליקציה</a>
        </div>
    </div>

    <script>
        const deepLink = <?= json_encode($deepLink ?? '') ?>;

        if (deepLink) {
            // Try to communicate with opener window (if exists)
            if (window.opener) {
                try {
                    window.opener.postMessage({
                        type: 'apple_auth',
                        deepLink: deepLink
                    }, '*');
                    setTimeout(() => window.close(), 500);
                } catch (e) {
                    console.error('Failed to send message:', e);
                }
            }

            const url = new URL(deepLink);
            const intentUrl = 'intent://auth/apple/callback' + url.search + '#Intent;scheme=com.simpleai.app;package=com.simpleai.app;S.browser_fallback_url=https://dev.simpleai.co.il;end';

            // Try opening the app automatically
            setTimeout(() => window.location.href = deepLink, 100);
            setTimeout(() => window.location.href = intentUrl, 300);

            // Setup manual link
            setTimeout(() => {
                const manualLink = document.getElementById('manualLink');
                manualLink.href = intentUrl;
                manualLink.onclick = function(e) {
                    e.preventDefault();
                    try {
                        window.location.replace(intentUrl);
                    } catch (ex) {
                        try {
                            window.location.replace(deepLink);
                        } catch (ex2) {
                            console.error('Failed to open app:', ex2);
                        }
                    }
                    return false;
                };
            }, 500);

            // Show manual link after 1 second
            setTimeout(() => {
                document.querySelector('.message').textContent = 'לחץ על הכפתור למטה כדי לחזור לאפליקציה';
            }, 1000);
        } else {
            document.querySelector('.message').textContent = 'שגיאה: לא נמצא קישור';
        }
    </script>
</body>

</html>