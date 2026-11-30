# Integrator documentation site

The sources of the documentation for developers who integrate OpenStudioCMS into their application: MkDocs with the Material theme, pages in `docs/`, configuration in `mkdocs.yml`. The rules that keep it true to `main` are in `docs/contributing-to-these-docs.md`.

Build it locally from the root of the repository, with Docker:

```shell
docker run --rm -v "$PWD":/docs squidfunk/mkdocs-material:9.5.50 build --strict -f docs/site/mkdocs.yml -d /tmp/site
```

Or preview it while you write (http://localhost:8000):

```shell
docker run --rm -it -p 8000:8000 -v "$PWD":/docs squidfunk/mkdocs-material:9.5.50 serve -f docs/site/mkdocs.yml -a 0.0.0.0:8000
```

Without Docker, in a virtual environment: `python3 -m venv .venv && .venv/bin/pip install mkdocs-material==9.5.50 && .venv/bin/mkdocs build --strict -f docs/site/mkdocs.yml`.

Nothing publishes the site yet.
