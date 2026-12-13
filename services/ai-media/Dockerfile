FROM python:3.13-slim
WORKDIR /srv
# poppler-utils provides pdftotext, the most accurate text extraction for syllabus and paper PDFs
# glTF-Transform (Node) optimises 3D models for low-cost phones
RUN apt-get update && apt-get install -y --no-install-recommends poppler-utils nodejs npm \
    && npm install -g @gltf-transform/cli@4 && npm cache clean --force && rm -rf /var/lib/apt/lists/*
COPY pyproject.toml ./
COPY app ./app
RUN pip install --no-cache-dir .
EXPOSE 8001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
