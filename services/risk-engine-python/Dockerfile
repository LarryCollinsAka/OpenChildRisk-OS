# ================================================
# OpenChildRisk OS — Risk Engine Dockerfile
# ================================================
# Python 3.11 slim for minimal image size
# Critical for low-bandwidth deployments
# in Sub-Saharan Africa field environments

FROM python:3.11-slim AS runtime

# Set working directory
WORKDIR /app

# Copy requirements first for Docker layer caching
# This means pip install only reruns when
# requirements.txt changes — faster rebuilds
COPY requirements.txt .

# Install dependencies
# No cache to keep image size small
RUN pip install --no-cache-dir -r requirements.txt

# Keep source readable by the unprivileged staging worker even with a private build directory.
COPY --chmod=u=rwX,go=rX . .

# Expose port 8001
# Laravel communicates with this service on this port
EXPOSE 8001

# The private staging service never installs packages at runtime.
FROM runtime AS staging
RUN apt-get -o APT::Update::Error-Mode=any update && \
    DEBIAN_FRONTEND=noninteractive apt-get install -y --only-upgrade --no-install-recommends --no-remove \
        libc-bin libc6 libssl3t64 openssl openssl-provider-legacy \
        libzstd1 login.defs passwd && \
    rm -rf /var/lib/apt/lists/*
RUN python -m pip check \
    && python -m pip uninstall -y setuptools pip \
    && python -c "import shutil, ensurepip; shutil.rmtree(ensurepip.__path__[0])"
USER 65534:65534
RUN python -B -c "from importlib.util import find_spec; assert all(find_spec(p) is None for p in ('pip', 'setuptools', 'ensurepip'))" \
    && python -B -c "import uvicorn; from main import app"
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8001", "--workers", "1"]

# Keep the original default target for other Compose environments.
FROM runtime AS standard

# Start the FastAPI service
# Host 0.0.0.0 required for Docker networking
# Reload disabled in production
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8001", "--workers", "2"]