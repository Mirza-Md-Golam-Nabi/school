"""Build Bengali user-guide PDFs from docs/documentation/user-guide markdown.

Output: docs/documentation/pdf/{admin,teacher,student}-guide.pdf

Requirements:
    - Python 3.9+
    - pip install markdown pypdf reportlab
    - Microsoft Edge or Google Chrome (used headless to print HTML to PDF,
      so Bengali conjuncts are shaped correctly)
    - A Bengali font; Windows ships "Nirmala UI"

Usage (from the project root):
    python docs/documentation/build-user-guide-pdf.py
"""
import io
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unicodedata

try:
    import markdown
    from pypdf import PdfReader, PdfWriter
    from reportlab.pdfgen import canvas
except ImportError:
    sys.exit("Missing packages. Run: pip install markdown pypdf reportlab")

DOCS_DIR = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.join(DOCS_DIR, "user-guide")
OUT_DIR = os.path.join(DOCS_DIR, "pdf")
WORK = os.path.join(tempfile.gettempdir(), "school-user-guide-build")
PDF_WAIT_SECONDS = 300

BROWSER_CANDIDATES = [
    r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
    r"C:\Program Files\Microsoft\Edge\Application\msedge.exe",
    r"C:\Program Files\Google\Chrome\Application\chrome.exe",
    r"C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
    "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome",
    "/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge",
]


def find_browser() -> str:
    for path in BROWSER_CANDIDATES:
        if os.path.exists(path):
            return path
    for name in ("msedge", "google-chrome", "chromium", "chromium-browser", "chrome"):
        found = shutil.which(name)
        if found:
            return found
    sys.exit("Microsoft Edge or Google Chrome not found.")

ALL_FEATURES = [f"features/{n}" for n in sorted(os.listdir(os.path.join(ROOT, "features")))]

BOOKS = [
    {
        "slug": "admin-guide",
        "title": "অ্যাডমিন নির্দেশিকা",
        "audience": "সুপার অ্যাডমিন, অ্যাডমিন ও অফিস স্টাফের জন্য",
        "files": ["00-getting-started.md", "panels/admin-panel.md", *ALL_FEATURES],
    },
    {
        "slug": "teacher-guide",
        "title": "শিক্ষক নির্দেশিকা",
        "audience": "শিক্ষকদের জন্য",
        "files": ["00-getting-started.md", "panels/teacher-panel.md"],
    },
    {
        "slug": "student-guide",
        "title": "শিক্ষার্থী ও অভিভাবক নির্দেশিকা",
        "audience": "শিক্ষার্থী ও অভিভাবকদের জন্য",
        "files": ["00-getting-started.md", "panels/student-panel.md"],
    },
]


def slugify(value: str, separator: str = "-") -> str:
    """GitHub-style slug that keeps Bengali letters and vowel signs."""
    value = re.sub(r"<[^>]+>", "", value).strip().lower()
    kept = []
    for ch in value:
        cat = unicodedata.category(ch)
        if ch in "-_" or cat[0] in "LMN":
            kept.append(ch)
        elif ch == " ":
            kept.append("-")
    return "".join(kept)


def file_anchor(path: str) -> str:
    return "file-" + re.sub(r"[^a-z0-9]+", "-", path.lower()).strip("-")


def convert(path: str, included: set) -> str:
    with open(os.path.join(ROOT, path), encoding="utf-8") as fh:
        text = fh.read()

    # Drop screenshot placeholders - the PDF has no images yet.
    text = re.sub(r"^\s*`\[স্ক্রিনশট:[^\]]*\]`\s*$\n?", "", text, flags=re.M)
    # Drop the per-file manual TOC (the book has its own).
    text = re.sub(r"^## সূচিপত্র\s*\n(?:\s*\n|\s*- \[.*\n)+(?:---\s*\n)?", "", text, flags=re.M)

    base_dir = os.path.dirname(path)

    def fix_link(m):
        label, target = m.group(1), m.group(2)
        if target.startswith(("http://", "https://", "#", "mailto:")):
            return m.group(0)
        file_part, _, frag = target.partition("#")
        resolved = os.path.normpath(os.path.join(base_dir, file_part)).replace("\\", "/")
        if resolved in included:
            return f"[{label}](#{frag or file_anchor(resolved)})"
        return f"**{label}**"

    text = re.sub(r"\[([^\]]+)\]\(([^)\s]+)\)", fix_link, text)

    html = markdown.markdown(
        text,
        extensions=["tables", "fenced_code", "toc", "sane_lists", "attr_list"],
        extension_configs={"toc": {"slugify": slugify}},
    )
    # Style callouts: paragraphs starting with bold "সতর্কতা:", "টিপস:", "মনে রাখুন:"
    for word, cls in (("সতর্কতা:", "warn"), ("টিপস:", "tip"), ("মনে রাখুন:", "note")):
        html = html.replace(f"<p><strong>{word}</strong>", f'<p class="callout {cls}"><strong>{word}</strong>')
    return f'<section class="chapter" id="{file_anchor(path)}">{html}</section>'


def build_toc(chapters_html: str) -> str:
    items = []
    for level, hid, inner in re.findall(r'<h([12]) id="([^"]+)">(.*?)</h\1>', chapters_html):
        label = re.sub(r"<[^>]+>", "", inner)
        items.append(f'<li class="toc-l{level}"><a href="#{hid}">{label}</a></li>')
    return '<nav class="toc"><h1 class="toc-title">সূচিপত্র</h1><ul>' + "".join(items) + "</ul></nav>"


CSS = """
@page { size: A4; margin: 18mm 16mm 20mm 16mm; }
* { box-sizing: border-box; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { font-family: "Segoe UI", "Nirmala UI", sans-serif; font-size: 10.5pt; line-height: 1.75; color: #1f2933; margin: 0; }
.cover { height: 257mm; display: flex; flex-direction: column; justify-content: center; padding: 0 8mm;
         border-left: 6mm solid #0f766e; page-break-after: always; }
.cover .kicker { color: #0f766e; font-size: 13pt; font-weight: 700; letter-spacing: .5px; }
.cover h1 { font-size: 30pt; line-height: 1.35; margin: 6mm 0 4mm; border: 0; color: #102a43; }
.cover .aud { font-size: 14pt; color: #486581; }
.cover .meta { margin-top: 30mm; font-size: 10pt; color: #627d98; }
.toc { page-break-after: always; }
.toc-title { margin-top: 0; }
.toc ul { list-style: none; padding: 0; margin: 0; }
.toc li { padding: 1.2mm 0; border-bottom: 1px dotted #d9e2ec; }
.toc a { color: inherit; text-decoration: none; }
.toc-l1 { font-weight: 700; font-size: 11.5pt; margin-top: 3mm; color: #0f766e; }
.toc-l2 { padding-left: 7mm !important; font-size: 10pt; }
.chapter { page-break-before: always; }
h1 { font-size: 20pt; color: #102a43; border-bottom: 2.5px solid #0f766e; padding-bottom: 2mm; margin: 0 0 5mm; line-height: 1.4; }
h2 { font-size: 14.5pt; color: #0f766e; margin: 8mm 0 3mm; line-height: 1.45; page-break-after: avoid; }
h3 { font-size: 12pt; color: #243b53; margin: 6mm 0 2mm; page-break-after: avoid; }
h4 { font-size: 11pt; color: #334e68; margin: 5mm 0 2mm; page-break-after: avoid; }
p { margin: 0 0 2.6mm; }
ul, ol { margin: 0 0 3mm; padding-left: 7mm; }
li { margin: .6mm 0; }
a { color: #0e7490; text-decoration: none; }
strong { color: #102a43; }
code { font-family: Consolas, "Nirmala UI", monospace; font-size: 9.2pt; background: #f0f4f8; padding: .3mm 1.3mm; border-radius: 3px; }
pre { background: #f0f4f8; padding: 3mm 4mm; border-radius: 4px; white-space: pre-wrap; page-break-inside: avoid; }
pre code { background: none; padding: 0; }
table { width: 100%; border-collapse: collapse; margin: 2mm 0 4mm; font-size: 9.6pt; page-break-inside: auto; }
tr { page-break-inside: avoid; }
th { background: #0f766e; color: #fff; text-align: left; font-weight: 700; }
th, td { border: 1px solid #bcccdc; padding: 1.6mm 2.4mm; vertical-align: top; }
tbody tr:nth-child(even) td { background: #f5f8fa; }
blockquote { margin: 3mm 0; padding: 2mm 4mm; border-left: 3px solid #9fb3c8; background: #f5f8fa; color: #334e68; }
blockquote p:last-child { margin-bottom: 0; }
hr { border: 0; border-top: 1px solid #d9e2ec; margin: 5mm 0; }
.callout { padding: 2mm 3.5mm; border-radius: 4px; border-left: 3px solid; }
.callout.warn { background: #fff4e5; border-color: #d97706; }
.callout.tip { background: #e6f6f4; border-color: #0f766e; }
.callout.note { background: #eaf2fb; border-color: #2563eb; }
"""


def add_page_numbers(src: str, dst: str, label: str) -> None:
    writer = PdfWriter(clone_from=src)
    total = len(writer.pages)
    for i, page in enumerate(writer.pages):
        if i > 0:
            w, h = float(page.mediabox.width), float(page.mediabox.height)
            buf = io.BytesIO()
            c = canvas.Canvas(buf, pagesize=(w, h))
            c.setFont("Helvetica", 8)
            c.setFillColorRGB(0.45, 0.52, 0.6)
            c.drawCentredString(w / 2, 22, f"{i + 1} / {total}")
            c.drawRightString(w - 45, 22, label)
            c.save()
            buf.seek(0)
            page.merge_page(PdfReader(buf).pages[0])
    writer.add_metadata({"/Title": label, "/Author": "School Management System"})
    with open(dst, "wb") as fh:
        writer.write(fh)


def remove_old_profiles() -> None:
    """Best effort: profiles a stuck browser still holds stay until it exits."""
    for name in os.listdir(WORK):
        if name.startswith("edge-profile"):
            shutil.rmtree(os.path.join(WORK, name), ignore_errors=True)


def pdf_is_complete(path: str) -> bool:
    """The file ends with the PDF trailer, so the browser finished writing it."""
    try:
        with open(path, "rb") as fh:
            fh.seek(max(0, os.path.getsize(path) - 1024))
            return b"%%EOF" in fh.read()
    except OSError:
        return False


def wait_for_pdf(path: str) -> None:
    """The browser can return before the PDF is written (e.g. when it hands
    the job to another instance), so wait until the file is complete and its
    size has stopped changing."""
    deadline = time.monotonic() + PDF_WAIT_SECONDS
    last_size = -1
    while time.monotonic() < deadline:
        size = os.path.getsize(path) if os.path.exists(path) else -1
        if size > 0 and size == last_size and pdf_is_complete(path):
            return
        last_size = size
        time.sleep(0.5)
    sys.exit(f"Timed out after {PDF_WAIT_SECONDS}s waiting for the browser to write {path}. "
             "Close any stuck headless Edge / Chrome and run again.")


def print_to_pdf(browser: str, html_path: str, raw_pdf: str) -> None:
    # A fresh profile per run: with a shared one, a browser instance already
    # using it (e.g. left stuck by an earlier run) takes the job, and the
    # process started here exits at once without writing the PDF.
    profile = tempfile.mkdtemp(prefix="edge-profile-", dir=WORK)
    try:
        subprocess.run([
            browser, "--headless=new", "--disable-gpu", "--no-pdf-header-footer",
            "--generate-pdf-document-outline", f"--user-data-dir={profile}",
            f"--print-to-pdf={raw_pdf}", "file:///" + html_path.replace("\\", "/"),
        ], check=True, timeout=PDF_WAIT_SECONDS)
        wait_for_pdf(raw_pdf)
    finally:
        shutil.rmtree(profile, ignore_errors=True)


def main() -> None:
    browser = find_browser()
    os.makedirs(WORK, exist_ok=True)
    os.makedirs(OUT_DIR, exist_ok=True)
    remove_old_profiles()
    for book in BOOKS:
        included = set(book["files"])
        chapters = "".join(convert(f, included) for f in book["files"])
        html = f"""<!doctype html><html lang="bn"><head><meta charset="utf-8">
<title>{book['title']}</title><style>{CSS}</style></head><body>
<div class="cover"><div class="kicker">স্কুল ম্যানেজমেন্ট সিস্টেম</div>
<h1>{book['title']}</h1><div class="aud">{book['audience']}</div>
<div class="meta">ব্যবহারকারী নির্দেশিকা - ধাপে ধাপে ব্যবহারের নিয়ম</div></div>
{build_toc(chapters)}{chapters}</body></html>"""
        html_path = os.path.join(WORK, book["slug"] + ".html")
        raw_pdf = os.path.join(WORK, book["slug"] + "-raw.pdf")
        with open(html_path, "w", encoding="utf-8") as fh:
            fh.write(html)
        if os.path.exists(raw_pdf):
            os.remove(raw_pdf)
        print_to_pdf(browser, html_path, raw_pdf)
        final = os.path.join(OUT_DIR, book["slug"] + ".pdf")
        add_page_numbers(raw_pdf, final, "School Management - " + book["slug"].replace("-", " ").title())
        print(book["slug"], len(PdfReader(final).pages), "pages ->", final)


if __name__ == "__main__":
    main()
