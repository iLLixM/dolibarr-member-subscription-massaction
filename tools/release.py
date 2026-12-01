#!/usr/bin/env python3
"""Validate a release, prepare a verified GitHub draft, or verify publication."""
# Copyright (C) 2026 iLLixM
# SPDX-License-Identifier: GPL-3.0-or-later

from dataclasses import dataclass
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
from urllib.error import HTTPError
from urllib.parse import quote, urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
import zipfile

REPOSITORY = "iLLixM/dolibarr-member-subscription-massaction"
WEB = f"https://github.com/{REPOSITORY}"
API = f"https://api.github.com/repos/{REPOSITORY}"
UPLOAD = f"https://uploads.github.com/repos/{REPOSITORY}"
MAIN = "refs/heads/main"
CI = ".github/workflows/ci.yml"
WORKFLOW = ".github/workflows/release.yml"
SHA = re.compile(r"[0-9a-f]{40}")
DIGEST = re.compile(r"[0-9a-f]{64}")
REFERENCE = re.compile(rf"{re.escape(WEB)}/(?:issues|pull)/[1-9][0-9]*(?:#(?:issuecomment|pullrequestreview)-[1-9][0-9]*)?")
PROVENANCE = "Verified release provenance"
PROVENANCE_OPEN = f"<details>\n<summary>{PROVENANCE}</summary>"
PROVENANCE_CLOSE = "</details>"
RECORD = "verified-preparation.json"
RECORD_LIMIT = 64 * 1024
PERSIST_STEP = "Persist verified preparation record"
READY_STEP = "Report readiness"
BUILDER = Path(__file__).with_name("build-release.py")
spec = importlib.util.spec_from_file_location("release_builder", BUILDER)
builder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(builder)


def require(condition, message):
    if not condition:
        raise ValueError(message)


def positive(value):
    return type(value) is int and value > 0


def unique_keys(pairs):
    result = dict(pairs)
    require(len(result) == len(pairs), "Duplicate JSON key")
    return result


def parse_json(data):
    return json.loads(data, object_pairs_hook=unique_keys)


def action_url(run):
    return f"{WEB}/actions/runs/{run['id']}/attempts/{run['attempt']}"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class GitHub:
    def __init__(self, token):
        require(bool(token), "GitHub token unavailable")
        self.token = token
        self.opener = build_opener(NoRedirect())

    def request(self, path, *, data=None, upload=False, binary_size=None, allow_missing=False):
        url = (UPLOAD if upload else API) + path
        method = "POST" if data is not None else "GET"
        artifact_zip = bool(re.fullmatch(r"/actions/artifacts/[1-9][0-9]*/zip", path))
        headers = {
            "Authorization": f"Bearer {self.token}",
            "Accept": "application/vnd.github+json" if binary_size is None or artifact_zip else "application/octet-stream",
            "X-GitHub-Api-Version": "2022-11-28",
        }
        if data is not None:
            headers["Content-Type"] = "application/octet-stream" if upload else "application/json"
            if not upload:
                data = json.dumps(data).encode()
        expected = 201 if method == "POST" else 200
        limit = binary_size if binary_size is not None else 10_000_000

        def read(request):
            with self.opener.open(request, timeout=60) as response:
                require(response.status == expected, f"Unexpected HTTP status for {method} {path}")
                result = response.read(limit + 1)
                require(len(result) <= limit, f"Unexpected response size for {method} {path}")
                return result

        try:
            result = read(Request(url, data=data, headers=headers, method=method))
        except HTTPError as error:
            if error.code == 404 and allow_missing:
                return None
            if error.code != 302 or binary_size is None:
                raise ValueError(f"GitHub {method} {path} returned HTTP {error.code}") from None
            location = error.headers.get("Location", "")
            target = urlsplit(location)
            storage = (".githubusercontent.com", ".blob.core.windows.net") if artifact_zip else (".githubusercontent.com",)
            require(target.scheme == "https" and target.netloc == target.hostname
                    and (target.hostname or "").endswith(storage), "Unexpected GitHub download redirect")
            # The signed storage URL does not need the API token. Never forward it.
            try:
                result = read(Request(location))
            except OSError:
                raise ValueError("GitHub storage download failed") from None
        if binary_size is not None:
            return result
        document = parse_json(result)
        require(isinstance(document, (dict, list)), "Malformed GitHub JSON response")
        return document

    def pages(self, path, key=None, **filters):
        rows = []
        seen = set()
        total = None
        for page in range(1, 101):
            result = self.request(f"{path}?{urlencode(dict(filters, per_page=100, page=page))}")
            if key:
                require(isinstance(result, dict), "Malformed GitHub collection")
                count = result.get("total_count")
                require(type(count) is int and count >= 0 and (total is None or total == count),
                        "Unstable or missing GitHub collection total")
                total = count
                result = result.get(key)
            require(isinstance(result, list) and len(result) <= 100, "Malformed GitHub page")
            for row in result:
                require(isinstance(row, dict) and positive(row.get("id")) and row["id"] not in seen,
                        "Ambiguous GitHub collection identity")
                seen.add(row["id"])
                rows.append(row)
            if len(result) < 100 or len(rows) == total:
                require(total is None or total == len(rows), "Incomplete GitHub collection")
                return rows
        raise ValueError("GitHub collection exceeds the verification bound")


@dataclass(frozen=True)
class Selection:
    version: str
    source: str
    procedure: str
    qualification: str
    dry_run: bool

    def __post_init__(self):
        require(builder.valid_version(self.version) and len(self.version) <= 80, "Invalid release version")
        require(isinstance(self.source, str) and SHA.fullmatch(self.source), "Expected full lowercase source SHA")
        require(self.procedure in ("standard", "extended"), "Invalid release procedure")
        require(isinstance(self.qualification, str)
                and (not self.qualification or REFERENCE.fullmatch(self.qualification)), "Invalid qualification reference")
        require(self.procedure != "extended" or self.qualification,
                "Extended Release requires an issue or PR qualification reference")
        require(type(self.dry_run) is bool, "Expected a boolean dry-run input")
        require(self.dry_run or not re.search(r"(?:^|[.-])dev(?:$|[.+-])", self.version.split("+", 1)[0].partition("-")[2], re.I),
                "Development versions are limited to dry-run")

    @property
    def prerelease(self):
        return "-" in self.version.split("+", 1)[0]


def dispatch(event, env):
    require(env.get("GITHUB_EVENT_NAME") == "workflow_dispatch" and env.get("GITHUB_REF") == MAIN
            and event.get("ref") in ("main", MAIN), "Select workflow_dispatch on main")
    inputs = event["inputs"]
    require(inputs["dry_run"] in ("true", "false"), "Expected dry-run true or false")
    selection = Selection(inputs["version"], inputs["source_commit"], inputs["procedure"],
                          inputs.get("qualification", ""), inputs["dry_run"] == "true")
    require(selection.source == env.get("GITHUB_SHA") == env.get("GITHUB_WORKFLOW_SHA")
            == builder.git("rev-parse", "HEAD").decode().strip(), "Dispatch, workflow and checkout source must agree")
    return selection


def repository_event(event, env):
    require(env.get("GITHUB_REPOSITORY", "").lower() == REPOSITORY.lower()
            and event["repository"]["full_name"].lower() == REPOSITORY.lower()
            and event["repository"]["default_branch"] == "main", "Unexpected repository or default branch")


def main_source(api, source):
    ref = api.request("/git/ref/heads/main")
    require(ref["ref"] == MAIN and ref["object"]["type"] == "commit" and ref["object"]["sha"] == source,
            "Remote main differs from the selected source")


def tag_source(api, version, *, allow_missing=False):
    ref = api.request("/git/ref/tags/" + quote(version, safe=""), allow_missing=allow_missing)
    if ref is None:
        return None
    require(ref["ref"] == f"refs/tags/{version}", "GitHub returned an unexpected tag ref")
    obj = ref["object"]
    seen = set()
    while obj.get("type") == "tag":
        sha = obj["sha"]
        require(SHA.fullmatch(sha) and sha not in seen and len(seen) < 8, "Ambiguous annotated tag")
        seen.add(sha)
        annotation = api.request(f"/git/tags/{sha}")
        require(annotation["sha"] == sha, "Unexpected annotated tag identity")
        obj = annotation["object"]
    require(obj.get("type") == "commit" and SHA.fullmatch(obj["sha"]), "Release tag does not resolve to a commit")
    return obj["sha"]


def matching_releases(api, tags):
    matches = []
    for release in api.pages("/releases"):
        require(isinstance(release.get("tag_name"), str) and type(release.get("draft")) is bool,
                "Malformed existing release state")
        if release["tag_name"] in tags:
            matches.append(release)
    return matches


def no_collision(api, selection):
    tags = {selection.version, f"v{selection.version}"}
    require(not matching_releases(api, tags), "A matching draft or release already exists")
    for tag in sorted(tags):
        require(tag_source(api, tag, allow_missing=True) is None, "A matching release tag already exists")


def expected_jobs(source):
    # Read the committed CI contract. Keep its existing include-row and job-name syntax
    # explicit here so a workflow restructuring fails closed instead of omitting jobs.
    yaml = builder.git("show", f"{source}:{CI}").decode()
    require(len(re.findall(r"(?m)^    name: PHP \$\{\{ matrix\.php \}\} / Dolibarr \$\{\{ matrix\.core \}\}$", yaml)) == 1,
            "Unexpected Standard CI job-name template")
    blocks = re.findall(r"(?m)^      matrix:\n        include:\n((?:          [^\n]+\n)+)", yaml)
    require(len(blocks) == 1, "Expected one Standard CI include matrix")
    entry = r"          - php: '([0-9]+\.[0-9]+)'\n            core: '([0-9]+\.[0-9]+\.[0-9]+)'\n            core-ref: [0-9a-f]{40}\n"
    rows = re.findall(entry, blocks[0])
    require(rows and not re.sub(entry, "", blocks[0]), "Unsupported Standard CI matrix format")
    names = {f"PHP {php} / Dolibarr {core}" for php, core in rows}
    require(len(names) == len(rows), "Duplicate Standard CI matrix lane")
    return names


def workflow_id(api, path):
    workflow = api.request(f"/actions/workflows/{Path(path).name}")
    require(workflow["path"] == path and positive(workflow["id"]), "Unexpected GitHub workflow identity")
    return workflow["id"]


def run_identity(run, workflow, path, event, source):
    require(run["workflow_id"] == workflow and run["path"] == path
            and run["event"] == event and run["head_branch"] == "main" and run["head_sha"] == source
            and run["repository"]["full_name"].lower() == REPOSITORY.lower()
            and run["head_repository"]["full_name"].lower() == REPOSITORY.lower()
            and all(positive(run[key]) for key in ("id", "run_number", "run_attempt")), "Unexpected workflow run identity")


def success(record):
    require(record["status"] == "completed" and record["conclusion"] == "success",
            "Required workflow run or job did not succeed")


def recorded_run(api, reference, workflow, path, event, source):
    require(isinstance(reference, dict) and set(reference) == {"id", "attempt"}
            and all(positive(value) for value in reference.values()), "Invalid workflow attempt reference")
    run = api.request(f"/actions/runs/{reference['id']}/attempts/{reference['attempt']}")
    run_identity(run, workflow, path, event, source)
    require(run["id"] == reference["id"] and run["run_attempt"] == reference["attempt"],
            "Unexpected workflow attempt")
    success(run)
    return run


def verify_ci(api, source, reference=None):
    workflow = workflow_id(api, CI)
    latest_required = reference is None
    if latest_required:
        runs = api.pages(f"/actions/workflows/{workflow}/runs", "workflow_runs",
                         event="push", branch="main", head_sha=source)
        require(runs, "No exact-source Standard CI run found")
        for run in runs:
            run_identity(run, workflow, CI, "push", source)
        require(len({run["run_number"] for run in runs}) == len(runs), "Ambiguous Standard CI run order")
        latest = max(runs, key=lambda run: run["run_number"])
        success(latest)
        reference = {"id": latest["id"], "attempt": latest["run_attempt"]}
    recorded_run(api, reference, workflow, CI, "push", source)
    jobs = api.pages(f"/actions/runs/{reference['id']}/attempts/{reference['attempt']}/jobs", "jobs")
    names = expected_jobs(source)
    require(len(jobs) == len(names) and {job["name"] for job in jobs} == names, "Incomplete Standard CI matrix")
    for job in jobs:
        require(job["run_id"] == reference["id"] and job["run_attempt"] == reference["attempt"]
                and job["head_sha"] == source, "Unexpected Standard CI job identity")
        success(job)
    if latest_required:
        current = api.request(f"/actions/runs/{reference['id']}")
        run_identity(current, workflow, CI, "push", source)
        require(current["id"] == reference["id"] and current["run_attempt"] == reference["attempt"],
                "Standard CI attempt changed during verification")
        success(current)
    return reference


def expected_assets(version):
    return f"module_{builder.MODULE}-{version}.zip", "SHA256SUMS"


def source_tree(selection):
    source = selection.source
    require(builder.git("rev-parse", f"{source}^{{commit}}").decode().strip() == source,
            "Selected Git commit is unavailable")
    descriptor = {name: builder.git("show", f"{source}:{name}") for name in (builder.DESCRIPTOR, "composer.json")}
    require(builder.module_version(descriptor) == selection.version, "Requested version differs from committed version")
    return builder.git("rev-parse", f"{source}^{{tree}}").decode().strip()


def verify_package(files, identity, selection, tree):
    name, sums = expected_assets(selection.version)
    require(set(files) == {name, sums}, "Unexpected package file set")
    package = files[name]
    digest = builder.sha256(package)
    expected = {
        "source_commit": selection.source, "source_tree": tree, "version": selection.version,
        "module": builder.MODULE, "module_id": builder.MODULE_ID, "files": len(builder.RELEASE_FILES),
        "zip": name, "zip_bytes": len(package), "zip_sha256": digest,
    }
    require(identity == expected, "Package bytes or build identity differ")
    require(files[sums] == f"{digest}  {name}\n".encode("ascii"), "Invalid package checksum")
    with zipfile.ZipFile(io.BytesIO(package)) as archive:
        entries = archive.namelist()
        require(entries == sorted(f"{builder.MODULE}/{item}" for item in builder.RELEASE_FILES)
                and archive.testzip() is None, "Package inventory or ZIP integrity differs")
        for relative in builder.RELEASE_FILES:
            require(archive.read(f"{builder.MODULE}/{relative}") == builder.git("show", f"{selection.source}:{relative}"),
                    f"Packaged committed blob differs: {relative}")


def load_assets(directory):
    items = list(directory.iterdir())
    require(all(item.is_file() and not item.is_symlink() for item in items), "Unexpected artifact entry")
    return {item.name: item.read_bytes() for item in items}


def build_package(selection, tree, directory):
    require(not directory.exists(), "Build requires a new output directory")
    report = parse_json(subprocess.check_output([sys.executable, str(BUILDER), selection.source, str(directory)]))
    require(report.pop("status") == "STRUCTURAL PASS" and report.pop("output_dir") == str(directory.absolute()),
            "Invalid builder report")
    files = load_assets(directory)
    verify_package(files, report, selection, tree)
    return files, report


def validate(api, selection, output):
    main_source(api, selection.source)
    tree = source_tree(selection)
    no_collision(api, selection)
    ci = verify_ci(api, selection.source)
    with tempfile.TemporaryDirectory() as temp:
        first, report = build_package(selection, tree, Path(temp) / "first")
        second, repeat = build_package(selection, tree, Path(temp) / "second")
        require(first == second and report == repeat, "Committed builds differ")
    output.mkdir()
    for name, data in first.items():
        (output / name).write_bytes(data)
    return {"package": report, "ci": ci}


def release_body(selection, provenance):
    changelog = builder.git("show", f"{selection.source}:CHANGELOG.md").decode()
    version = re.escape(selection.version)
    heading = rf"(?m)^## (?:{version}|\[{version}\])(?=[ \t]|$)"
    sections = list(re.finditer(heading, changelog))
    require(len(sections) == 1, "Expected one version section in the committed changelog")
    section = changelog[sections[0].end():].partition("\n")[2]
    notes = re.split(r"(?m)^## ", section, maxsplit=1)[0].strip()
    require(notes and PROVENANCE not in notes, "Invalid version section in the committed changelog")
    return (f"{notes}\n\n"
            f"See the [changelog]({WEB}/blob/{selection.source}/CHANGELOG.md). "
            "Use the module ZIP and SHA256SUMS below to install.\n\n"
            f"{PROVENANCE_OPEN}\n\n{provenance_links(provenance)}\n\n"
            "```json\n" + json.dumps(provenance, indent=2, sort_keys=True) +
            f"\n```\n\n{PROVENANCE_CLOSE}\n")


def provenance_links(provenance):
    return (f"Standard CI: {action_url(provenance['ci'])}\n"
            f"Preparation: {action_url(provenance['preparation'])}")


def check_editorial_context(text):
    """Check a bounded, standalone Markdown fragment, not arbitrary GFM rendering.

    Fences, comments and details must close within the fragment. Raw HTML
    block containers outside these supported forms are intentionally unsupported.
    """
    fence = None
    comment = False
    details = 0
    for line in text.splitlines():
        if fence:
            if re.fullmatch(r" {0,3}" + re.escape(fence[0]) + r"{" +
                            str(len(fence)) + r",}[ \t]*", line):
                fence = None
            continue
        if comment:
            if "-->" in line:
                require(not line.split("-->", 1)[1].strip(),
                        "Unsupported provenance context")
                comment = False
            continue
        opening = re.match(r"^ {0,3}(\x60{3,}|~{3,})(.*)$", line)
        if opening:
            fence = opening[1]
            require(fence[0] != "\x60" or "\x60" not in opening[2],
                    "Unsupported provenance context")
            continue
        # Standalone comments and details are supported; HTML inside a
        # completed fence/comment is literal and must not affect the state.
        stripped = line.strip()
        if stripped.startswith("<!--"):
            tail = stripped[4:]
            if "-->" in tail:
                require(not tail.split("-->", 1)[1].strip(),
                        "Unsupported provenance context")
            else:
                comment = True
            continue
        if re.fullmatch(r"<details(?:[ \t]+open)?>", stripped, re.IGNORECASE):
            details += 1
            continue
        if re.fullmatch(r"</details>", stripped, re.IGNORECASE):
            require(details > 0, "Unsupported provenance context")
            details -= 1
            continue
        if details and re.fullmatch(r"<summary>[^<>]*</summary>", stripped, re.IGNORECASE):
            continue
        # Reject unsupported raw HTML block openings, inline comment starts
        # and container markup that could carry a context across the boundary.
        # Ordinary inline Markdown and autolinks remain supported.
        require("<!--" not in line and "-->" not in line and
                not re.search(r"</?(?:details|summary)\b", line, re.IGNORECASE) and
                not re.match(r"^\s*(?:>[ \t]*)*(?:[-+*][ \t]+|\d{1,9}[.)][ \t]+)?"
                             r"[ \t]*<(?:[!?/]|[A-Za-z][A-Za-z0-9-]*(?=[ \t/>]|$))", line),
                "Unsupported provenance context")
    require(not fence and not comment and details == 0,
            "Unsupported provenance context")


def read_provenance(body):
    body = body.replace("\r\n", "\n")
    pattern = (rf"(?ms)^{re.escape(PROVENANCE_OPEN)}\n\n"
               r"(Standard CI: [^\n]+\nPreparation: [^\n]+)\n\n```json\n(.*?)^```\n\n"
               rf"{re.escape(PROVENANCE_CLOSE)}$")
    blocks = list(re.finditer(pattern, body))
    require(len(blocks) == 1 and body.count(PROVENANCE) == 1, "Missing or ambiguous release provenance")
    block = blocks[0]
    before, after = body[:block.start()], body[block.end():]
    require((not before or before.endswith("\n\n")) and
            (not after.strip() or after.startswith("\n\n")),
            "Unsupported provenance context")
    check_editorial_context(before)
    check_editorial_context(after)
    links, encoded = block.groups()
    provenance = parse_json(encoded)
    require(isinstance(provenance, dict) and
            set(provenance) == {"package", "ci", "preparation", "procedure", "qualification"},
            "Invalid provenance fields")
    require(links == provenance_links(provenance), "Technical provenance links differ")
    return provenance


def draft_identity(release, selection, draft):
    require(positive(release["id"]) and release["draft"] is draft
            and release["tag_name"] == selection.version and release["name"] == f"v{selection.version}"
            and release["target_commitish"] == selection.source
            and release["prerelease"] is selection.prerelease
            and (release["published_at"] is None if draft else isinstance(release["published_at"], str)
                 and bool(release["published_at"])), "Unexpected release identity or publication state")


def release_fields(release):
    keys = ("id", "draft", "tag_name", "name", "target_commitish", "prerelease", "published_at", "body")
    return tuple(release[key] for key in keys)


def verify_assets(api, release_id, files):
    path = f"/releases/{release_id}/assets"
    assets = api.pages(path)
    require(len(assets) == len(files) and {asset["name"] for asset in assets} == set(files),
            "Unexpected or missing release assets")
    verified = []
    for asset in assets:
        data = files[asset["name"]]
        require(asset["state"] == "uploaded" and type(asset["size"]) is int and asset["size"] == len(data),
                "Release asset metadata differs")
        actual = api.request(f"/releases/assets/{asset['id']}", binary_size=len(data))
        digest = builder.sha256(actual)
        require(actual == data and digest == builder.sha256(data), "Downloaded release asset differs")
        verified.append({"id": asset["id"], "name": asset["name"], "size": len(actual), "sha256": digest})
    keys = ("id", "name", "state", "size")
    inventory = {tuple(asset[key] for key in keys) for asset in assets}
    after = {tuple(asset[key] for key in keys) for asset in api.pages(path)}
    require(after == inventory, "Release assets changed during verification")
    return sorted(verified, key=lambda asset: asset["name"])


def prepare(api, selection, files, verified, preparation):
    require(not selection.dry_run, "Dry-run cannot enter the draft mutation path")
    tree = source_tree(selection)
    verify_package(files, verified["package"], selection, tree)
    require(verify_ci(api, selection.source) == verified["ci"], "Standard CI run or attempt changed")
    provenance = {**verified, "procedure": selection.procedure,
                  "qualification": selection.qualification, "preparation": preparation}
    body = release_body(selection, provenance)
    require(read_provenance(body) == provenance, "Generated release provenance differs")
    workflow = workflow_id(api, WORKFLOW)
    no_collision(api, selection)
    main_source(api, selection.source)
    release_id = None
    release_url = None
    try:
        created = api.request("/releases", data={
            "tag_name": selection.version, "target_commitish": selection.source,
            "name": f"v{selection.version}", "body": body, "draft": True,
            "prerelease": selection.prerelease, "make_latest": "false",
        })
        if isinstance(created, dict) and positive(created.get("id")):
            release_id = created["id"]
            release_url = f"{API}/releases/{release_id}"
            if isinstance(created.get("html_url"), str) and re.fullmatch(
                rf"{re.escape(WEB)}/releases/(?:tag|edit)/[A-Za-z0-9._+%-]+", created["html_url"]
            ):
                release_url = created["html_url"]
            print(f"DRAFT CREATED — VERIFICATION INCOMPLETE\nRelease ID: {release_id}\nDraft URL: {release_url}",
                  flush=True)
        draft_identity(created, selection, True)
        for name, data in files.items():
            uploaded = api.request(f"/releases/{release_id}/assets?{urlencode({'name': name})}",
                                   data=data, upload=True)
            require(uploaded["name"] == name and uploaded["state"] == "uploaded"
                    and uploaded["size"] == len(data), "Asset upload response does not match")
        release = api.request(f"/releases/{release_id}")
        draft_identity(release, selection, True)
        require(release["id"] == release_id and release["body"] == body, "Draft metadata changed")
        assets = verify_assets(api, release_id, files)
        tag = tag_source(api, selection.version, allow_missing=True)
        require(tag is None or tag == selection.source, "Draft tag resolved to a different commit")
        alias = f"v{selection.version}"
        require(tag_source(api, alias, allow_missing=True) is None, "An alternate release tag appeared")
        collisions = matching_releases(api, {selection.version, alias})
        require(len(collisions) == 1 and collisions[0]["id"] == release_id,
                "Draft listing does not have a unique release identity")
        require(release_fields(api.request(f"/releases/{release_id}")) == release_fields(release), "Draft changed during verification")
        record = {
            "schema": 1, "repository": REPOSITORY, "workflow": WORKFLOW, "workflow_id": workflow,
            "result": "verified_draft", "release_id": release_id, "tag": selection.version,
            "provenance": provenance, "assets": assets,
        }
        return record, release_url
    except (OSError, ValueError, KeyError, TypeError, AttributeError, IndexError) as error:
        known = f"{release_id} ({release_url})" if release_id else "unknown"
        # A failed POST can have had an effect even when no response ID was received.
        raise ValueError(f"Draft preparation incomplete. Release ID/URL: {known}. "
                         f"Reconcile GitHub state before taking any further action. {error}") from None


def preparation_record(api, preparation, source):
    workflow = workflow_id(api, WORKFLOW)
    run = recorded_run(api, preparation, workflow, WORKFLOW, "workflow_dispatch", source)
    run_id = preparation["id"]
    attempt = preparation["attempt"]
    jobs = api.pages(f"/actions/runs/{run_id}/attempts/{attempt}/jobs", "jobs")
    draft_jobs = [job for job in jobs if job["name"] == "Prepare and verify draft"]
    require(len(draft_jobs) == 1, "Draft verification job missing or ambiguous in preparation attempt")
    job = draft_jobs[0]
    require(job["run_id"] == run_id and job["run_attempt"] == attempt and job["head_sha"] == source,
            "Unexpected draft verification job identity")
    success(job)
    for name in (PERSIST_STEP, READY_STEP):
        steps = [step for step in job["steps"] if step["name"] == name]
        require(len(steps) == 1, "Preparation persistence or readiness step missing or ambiguous")
        success(steps[0])

    name = f"verified-release-preparation-attempt-{attempt}"
    artifacts = api.pages(f"/actions/runs/{run_id}/artifacts", "artifacts", name=name)
    require(len(artifacts) == 1 and artifacts[0]["name"] == name, "Preparation record missing or ambiguous")
    artifact = artifacts[0]
    binding = artifact["workflow_run"]
    require(binding["id"] == run_id and binding["head_sha"] == source and binding["head_branch"] == "main"
            and binding["repository_id"] == run["repository"]["id"]
            and binding["head_repository_id"] == run["head_repository"]["id"],
            "Preparation artifact belongs to another source, repository or run")
    require(artifact["expired"] is False, "Preparation record expired")
    size = artifact["size_in_bytes"]
    require(positive(size) and size <= RECORD_LIMIT, "Invalid preparation artifact size")
    data = api.request(f"/actions/artifacts/{artifact['id']}/zip", binary_size=size)
    require(len(data) == size and artifact["digest"] == "sha256:" + builder.sha256(data),
            "Preparation artifact digest or size differs")
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        require(archive.namelist() == [RECORD] and archive.getinfo(RECORD).file_size <= RECORD_LIMIT,
                "Unexpected preparation record ZIP contents")
        record = parse_json(archive.read(RECORD))
    require(isinstance(record, dict) and
            set(record) == {"schema", "repository", "workflow", "workflow_id", "result", "release_id",
                            "tag", "provenance", "assets"}
            and type(record["schema"]) is int and record["schema"] == 1
            and record["repository"] == REPOSITORY and record["workflow"] == WORKFLOW
            and record["workflow_id"] == workflow and record["result"] == "verified_draft"
            and positive(record["release_id"]) and isinstance(record["assets"], list)
            and record["provenance"]["preparation"] == preparation
            and record["provenance"]["package"]["source_commit"] == source,
            "Preparation record schema, source or execution identity differs")
    return record


def verify_publication(api, event, env):
    require(env.get("GITHUB_EVENT_NAME") == "release" and event["action"] == "published",
            "Expected a release publication event")
    release_id = event["release"]["id"]
    require(positive(release_id), "Invalid published release ID")
    release = api.request(f"/releases/{release_id}")
    require(release["id"] == release_id and release["tag_name"] == event["release"]["tag_name"],
            "Published event and release differ")
    provenance = read_provenance(release["body"])
    package = provenance["package"]
    selection = Selection(package["version"], package["source_commit"], provenance["procedure"],
                          provenance["qualification"], False)
    draft_identity(release, selection, False)
    tag = tag_source(api, selection.version)
    require(tag == selection.source == env.get("GITHUB_SHA")
            and env.get("GITHUB_REF") == f"refs/tags/{selection.version}", "Published tag and prepared source differ")
    require(builder.git("rev-parse", "HEAD").decode().strip() == tag,
            "Publication tooling checkout differs from the tagged source")
    record = preparation_record(api, provenance["preparation"], tag)
    require(record["release_id"] == release_id and record["tag"] == selection.version
            and record["provenance"] == provenance, "Published release identity or technical provenance differs from preparation")
    tree = source_tree(selection)
    verify_ci(api, tag, record["provenance"]["ci"])
    with tempfile.TemporaryDirectory() as temp:
        files, reproduced = build_package(selection, tree, Path(temp) / "published")
        require(record["provenance"]["package"] == reproduced, "Preparation record does not match the reproduced package")
        require(verify_assets(api, release_id, files) == record["assets"], "Published asset identities differ from preparation")
    require(release_fields(api.request(f"/releases/{release_id}")) == release_fields(release) and tag_source(api, selection.version) == tag,
            "Publication changed during verification")
    return {"release_id": release_id, "tag": selection.version, **package}


def summary(title, data):
    result = title + "\n\n```json\n" + json.dumps(data, indent=2, sort_keys=True) + "\n```\n"
    print(result)
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as stream:
        stream.write(result)


def report_ready(directory, env):
    artifact_id = env.get("PREPARATION_ARTIFACT_ID", "")
    digest = env.get("PREPARATION_ARTIFACT_DIGEST", "")
    require(re.fullmatch(r"[1-9][0-9]*", artifact_id) and DIGEST.fullmatch(digest),
            "Verified preparation record was not persisted successfully")
    record = parse_json((directory / RECORD).read_bytes())
    preparation = record["provenance"]["preparation"]
    require(preparation == {"id": int(env["GITHUB_RUN_ID"]), "attempt": int(env["GITHUB_RUN_ATTEMPT"])},
            "Local preparation record refers to a different execution")
    summary("READY TO PUBLISH", {**record, "preparation_url": action_url(preparation),
                                "record_artifact_id": int(artifact_id), "record_archive_sha256": digest})


def main():
    env = os.environ
    command = sys.argv[1]
    event = parse_json(Path(env["GITHUB_EVENT_PATH"]).read_bytes())
    repository_event(event, env)
    if command == "ready":
        require(not dispatch(event, env).dry_run, "Dry-run cannot report draft readiness")
        report_ready(Path(sys.argv[2]), env)
        return
    api = GitHub(env["GH_TOKEN"])
    if command == "published":
        summary("PUBLISHED RELEASE VERIFIED", verify_publication(api, event, env))
        return
    selection = dispatch(event, env)
    directory = Path(sys.argv[2])
    if command == "validate":
        verified = validate(api, selection, directory)
        with open(env["GITHUB_OUTPUT"], "a", encoding="utf-8") as stream:
            stream.write("identity=" + json.dumps(verified, separators=(",", ":")) + "\n")
        title = "DRY-RUN — BUILD AND PACKAGE VERIFIED" if selection.dry_run else "BUILD AND PACKAGE VERIFIED"
        summary(title, {**verified, "ci_url": action_url(verified["ci"])})
    elif command == "draft":
        preparation = {"id": int(env["GITHUB_RUN_ID"]), "attempt": int(env["GITHUB_RUN_ATTEMPT"])}
        verified = parse_json(env["VERIFIED_IDENTITY"])
        record, _ = prepare(api, selection, load_assets(directory), verified, preparation)
        target = Path(sys.argv[3])
        target.mkdir()
        with (target / RECORD).open("x", encoding="utf-8") as stream:
            json.dump(record, stream, sort_keys=True)
            stream.write("\n")
    else:
        raise ValueError("Unknown release command")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, AttributeError, IndexError,
            subprocess.CalledProcessError, zipfile.BadZipFile) as error:
        # Keep workflow annotations single-line. Do not print response bodies or tokens.
        print("Release verification failed: " + (str(error).splitlines() or [type(error).__name__])[0], file=sys.stderr)
        sys.exit(1)
