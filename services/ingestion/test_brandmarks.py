"""Regression checks for misleading official-page image candidates."""
import io
import sys
from pathlib import Path

import pytest
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'scripts'))
from refresh_brandmarks import candidates, image_asset


def test_unlinked_product_image_is_not_treated_as_a_homepage_identity():
    html = '<a><img src="/Auto-Loan.jpg" alt="Auto Loan"></a><header><a href="/"><img src="/bank-logo.png" alt="Bank"></a></header>'
    assert candidates(html, 'https://bank.example/') == [('https://bank.example/bank-logo.png', 'logo')]


def test_fully_transparent_response_is_rejected_instead_of_publishing_a_blank_logo():
    buffer = io.BytesIO()
    Image.new('RGBA', (125, 50), (255, 255, 255, 0)).save(buffer, format='PNG')
    with pytest.raises(ValueError, match='transparent'):
        image_asset(buffer.getvalue())
