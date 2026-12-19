<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Campaign Copilot</title>
<link rel="stylesheet" href="{{ asset('copilot.css') }}">
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
    <symbol id="plane" viewBox="0 0 24 24"><path d="M21 3 3 10l7 3 3 8zM10 13 21 3"/></symbol>
    <symbol id="bubble" viewBox="0 0 24 24"><path d="M6 4h12q3 0 3 3v8q0 3-3 3h-8l-6 3 1-4q-2-1-2-3V7q0-3 3-3Z"/></symbol>
    <symbol id="edit" viewBox="0 0 24 24"><path d="m4 16 13-13 4 4-13 13-5 1ZM14 6l4 4"/></symbol>
    <symbol id="search" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>
    <symbol id="out" viewBox="0 0 24 24"><path d="M10 4H4v16h6m-1-8h12m-5-5 5 5-5 5"/></symbol>
    <symbol id="spark" viewBox="0 0 24 24"><path d="M10 3q1 9 9 10-8 1-9 9-1-8-9-9 8-1 9-10ZM19 1v7m-3-3.5h6"/></symbol>
</svg>
@yield('content')
</body>
</html>
