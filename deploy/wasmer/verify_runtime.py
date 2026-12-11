"""Fail deployment verification unless the real collector dependencies work."""
import io
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'services/ingestion'))
sys.path.insert(0, str(ROOT / 'scripts'))

import lxml.etree
import pdfplumber
from PIL import Image
from pydantic import BaseModel
import expansion
import money
import refresh
import refresh_brandmarks

class Record(BaseModel):
    value: int

assert Record(value='42').value == 42
assert lxml.etree.fromstring(b'<root>ok</root>').text == 'ok'
image = Image.new('RGB', (8, 8), 'white')
output = io.BytesIO()
image.save(output, format='PNG')
assert Image.open(io.BytesIO(output.getvalue())).size == (8, 8)
pdf = ROOT / 'outputs/sahodcheck-2026-12-12/sources/current_wages.pdf'
with pdfplumber.open(pdf) as document:
    assert document.pages[0].extract_text()
    document.pages[0].extract_tables()
print(json.dumps({'python': sys.version, 'native_imports': 'passed', 'pdf_text_and_tables': 'passed',
                  'image_processing': 'passed', 'collector_imports': 'passed'}))
