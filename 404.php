<?php
/** Custom 404 / 403 page (configured in .htaccess). */
http_response_code(404);
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found · DCS Student Grade Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:Poppins,system-ui,sans-serif;
             background:linear-gradient(135deg,#0b3d91,#1a2fd4);color:#fff;text-align:center;padding:20px}
        h1{font-size:5rem;margin:0;line-height:1}
        p{opacity:.85}
        a{display:inline-block;margin-top:14px;padding:10px 22px;border-radius:999px;background:#fff;color:#0b3d91;
          text-decoration:none;font-weight:600}
    </style>
</head>
<body>
<div>
    <h1>404</h1>
    <h2>Page not found</h2>
    <p>The page you are looking for does not exist or you are not allowed to open it.</p>
    <a href="/">Back to the Grade Portal</a>
</div>
</body>
</html>
