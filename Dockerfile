# Runs the whole project (Apache, PHP and the Python models) on any host that accepts a Dockerfile.
# The database is separate: pass its address with the AQUA_DB_* variables described in README.md.
FROM php:8.2-apache-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql

COPY . /var/www/html/

RUN cd /var/www/html/ml \
    && python3 -m venv .venv \
    && .venv/bin/pip install --no-cache-dir -r requirements.txt \
    && .venv/bin/python generate_dataset.py \
    && .venv/bin/python train_model.py

EXPOSE 80
