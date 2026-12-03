$ErrorActionPreference = "Stop"

if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    Write-Error "Git is not installed or not in PATH."
    exit 1
}
if (Test-Path ".git") {
    Write-Host ".git already exists." -ForegroundColor Yellow
    exit 0
}

git init -b main
git add .gitignore .env.example config/ uploads/.htaccess
git commit -m "chore: initialize PHP project config, PDO MySQL connector, and upload security rules"

git add database/visitor_slideshow.sql
git commit -m "feat(db): add phpMyAdmin-importable MySQL InnoDB schema and default settings"

git add includes/
git commit -m "feat(security): implement magic-byte validation, GD EXIF stripping, and PDO repository"

git add api/
git commit -m "feat(api): add PHP upload, photo serving, playlist, event sync, privacy, and admin endpoints"

git add assets/ index.php tv.php my-photos.php admin.php
git commit -m "feat(ui): build upload, Smart TV slideshow, privacy portal, and host console UIs"

git add tests/ TEST_PLAN.md README.md ASSUMPTIONS.md ARCHITECTURE.md AI_LOG.md init_git_history.ps1 init_git_history.sh
git commit -m "docs(test): add PHP CLI test suite, test plan, and assignment documentation"

Write-Host "Incremental Git history created! Run 'git log --oneline'." -ForegroundColor Green
