"""Insert the public GoatCounter site code in the fresh deploy checkout."""
import os
from pathlib import Path
import re


def configure(source, code):
    if code == 'off':
        return source
    code = code or 'grad'
    if not re.fullmatch(r'[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?', code):
        raise ValueError("Expected the public GoatCounter site code, without a domain or URL")
    marker = "const endpoint = '';"
    if source.count(marker) != 1:
        raise ValueError("Missing or duplicate analytics endpoint")
    return source.replace(marker, f"const endpoint = 'https://{code}.goatcounter.com/count';")


if __name__ == '__main__':
    script = Path(__file__).parent / 'www/stats.js'
    script.write_text(configure(script.read_text(), os.getenv('GRAD_GOATCOUNTER_CODE', '')))
