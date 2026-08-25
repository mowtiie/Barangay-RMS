<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSS Test</title>
    <link rel="stylesheet" href="/Barangay-RMS/assets/css/base.css">
    <link rel="stylesheet" href="/Barangay-RMS/assets/css/components.css">
    <link rel="stylesheet" href="/Barangay-RMS/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Test Page</div>
            <nav class="navbar-menu">
                <span>CSS Test</span>
            </nav>
        </header>

        <div class="admin-layout">
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="#" class="active">Test Menu Item</a></li>
                </ul>
            </nav>

            <div class="main-content">
                <h1>CSS Styling Test</h1>
                <p>If you see this with a dark blue header, styled buttons, and a sidebar on the left, the CSS is loading correctly.</p>

                <div class="toolbar">
                    <div class="toolbar-actions">
                        <button class="btn btn-primary">Green Button (Primary)</button>
                        <button class="btn btn-secondary">Gray Button (Secondary)</button>
                        <button class="btn btn-danger">Red Button (Danger)</button>
                    </div>
                </div>

                <div class="alert alert-success">This is a success message (should be green)</div>
                <div class="alert alert-error">This is an error message (should be red)</div>

                <table class="table-striped">
                    <thead>
                        <tr>
                            <th>Test Header 1</th>
                            <th>Test Header 2</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>Row 1 Col 1</td><td>Row 1 Col 2</td></tr>
                        <tr><td>Row 2 Col 1</td><td>Row 2 Col 2</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
