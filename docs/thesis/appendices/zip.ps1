Add-Type -AssemblyName System.IO.Compression.FileSystem
$here = $PSScriptRoot
$names = @{ B = 'Appendix-B-census-code'; C = 'Appendix-C-evaluation-tool-and-test-documents'; D = 'Appendix-D-sample-input-output-reports' }
foreach ($k in $names.Keys) {
    $dst = Join-Path $here ($names[$k] + '.docx')
    if (Test-Path $dst) { Remove-Item $dst -Force }
    $zip = [System.IO.Compression.ZipFile]::Open($dst, 'Create')
    $base = Join-Path $here "stage\$k"
    Get-ChildItem $base -Recurse -File | ForEach-Object {
        $rel = $_.FullName.Substring($base.Length + 1).Replace('\', '/')
        [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $rel)
    }
    $zip.Dispose()
    Write-Output ($dst + ' ' + (Get-Item $dst).Length)
}
