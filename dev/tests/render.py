#!/usr/bin/env python3
"""Renders every page of the PDF files of a folder to PNG, for the visual check of the positions.

Needs pypdfium2 and Pillow. Usage: python3 -I render.py <folder> [scale]
"""
import glob
import os
import sys

import pypdfium2

folder = sys.argv[1]
scale = float(sys.argv[2]) if len(sys.argv) > 2 else 2.0
for path in sorted(glob.glob(os.path.join(folder, "*.pdf"))):
    document = pypdfium2.PdfDocument(path)
    for number in range(len(document)):
        image = document[number].render(scale=scale).to_pil()
        target = "%s-p%d.png" % (path[:-4], number + 1)
        image.save(target)
        print(target)
