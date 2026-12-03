#!/usr/bin/env python3
"""Compares the versions pinned in the Dockerfile with the newest releases.

Three things in the image are downloaded by version number, and the Dockerfile
is the only place that names them:

  wordpress   WP_VERSION                                    api.wordpress.org/core/version-check
  sqlite      SQLITE_PLUGIN_VERSION, SQLITE_PLUGIN_SHA256   api.wordpress.org/plugins/info
  wp-cli      WP_CLI_VERSION, WP_CLI_SHA256                 api.github.com (wp-cli/wp-cli releases)

Usage:
  bin/update-versions.py                  what is pinned, what is newest, and the
                                          lines that would change (changes nothing)
  bin/update-versions.py --json           the same as JSON, for update-check.yml
  bin/update-versions.py --apply wp-cli   rewrite the Dockerfile for one component
  bin/update-versions.py --dockerfile F   read (and with --apply, write) F instead

WordPress is asked the way a WordPress site asks: the site sends its version
and gets "offers" back. A newer release of the pinned branch (6.4.2 -> 6.4.3,
what WordPress installs by itself in the background: the security releases) is
taken first; only when the branch has nothing newer is the next branch offered.

A checksum is never copied from an API: the file is downloaded from the address
the Dockerfile uses and hashed here. For WP-CLI the result must also equal the
.sha256 file published with the release.

Needs Python 3.9 or newer and nothing else. In GitHub Actions the GITHUB_TOKEN
variable, when set, is sent to api.github.com only (a higher rate limit).
Exit codes: 0 done, 1 a source could not be read or did not make sense, 2 usage.
"""
import argparse
import difflib
import hashlib
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
USER_AGENT = "update-versions-script"

# A release version: digits and dots only. "7.2-RC1" and "3.1.0-beta.2" are
# not releases and are never proposed.
RELEASE = re.compile(r"^\d+(\.\d+){1,3}$")

# Files besides the Dockerfile that are searched for the old version number, so
# that a pull request can say where else it is written. They are reported, not
# rewritten: prose needs a reader, and a workflow file cannot be pushed with the
# token the update workflow has.
ALSO_SEARCHED = ("README.md", "fly.toml", "docs", "bin", "docker", ".github")


class Problem(Exception):
    """A source answered something this script cannot use."""


def fetch(url):
    """GET a URL and return the body. Two retries: these are public APIs."""
    headers = {"User-Agent": USER_AGENT, "Accept": "*/*"}
    token = os.environ.get("GITHUB_TOKEN")
    if token and urllib.parse.urlsplit(url).hostname == "api.github.com":
        headers["Authorization"] = "Bearer " + token
    last = None
    for attempt in range(3):
        if attempt:
            time.sleep(2 * attempt)
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=60) as answer:
                return answer.read()
        except urllib.error.HTTPError as error:
            last = "HTTP %d" % error.code
            if error.code in (401, 403, 404):
                break  # asking again will not change the answer
        except OSError as error:  # no network, DNS, timeout
            last = str(getattr(error, "reason", error))
    raise Problem("%s: %s" % (url, last))


def fetch_json(url):
    try:
        return json.loads(fetch(url))
    except ValueError:
        raise Problem("%s: the answer is not JSON" % url)


def key(version):
    """'6.4.3' -> (6, 4, 3, 0), for comparing. '6.4' counts as 6.4.0."""
    parts = [int(part) for part in version.split(".")]
    return tuple(parts + [0] * (4 - len(parts)))


def release(version, source):
    if not isinstance(version, str) or not RELEASE.match(version):
        raise Problem("%s: %r is not a release version" % (source, version))
    return version


def plain(value, pattern, source):
    """A value from an API that ends up in a pull request: it must look like one."""
    if not isinstance(value, str) or not re.match(pattern, value):
        raise Problem("%s: unexpected value %r" % (source, value))
    return value


def sha256_of(url):
    return hashlib.sha256(fetch(url)).hexdigest()


# --- the three components ---------------------------------------------------

def wordpress(pinned):
    api = "https://api.wordpress.org/core/version-check/1.7/?" + urllib.parse.urlencode(
        {"version": pinned["WP_VERSION"], "locale": "en_US"}
    )
    offers = fetch_json(api).get("offers")
    if not isinstance(offers, list) or not offers:
        raise Problem("%s: no offers in the answer" % api)

    current = pinned["WP_VERSION"]
    versions = {}
    for offer in offers:
        # "development" offers are nightly builds and betas.
        if offer.get("response") in ("upgrade", "autoupdate", "latest") and RELEASE.match(str(offer.get("version"))):
            versions[offer["version"]] = offer
    if not versions:
        raise Problem("%s: no release among the offers" % api)

    branch = key(current)[:2]
    same_branch = [v for v in versions if key(v)[:2] == branch and key(v) > key(current)]
    newer = [v for v in versions if key(v) > key(current)]
    if same_branch:
        newest, kind = max(same_branch, key=key), "maintenance or security release of the same branch"
    elif newer:
        newest, kind = max(newer, key=key), "new branch"
    else:
        return {"newest": current}

    notes = []
    offer = versions[newest]
    if offer.get("php_version"):
        notes.append("WordPress %s needs PHP %s or newer." % (newest, plain(offer["php_version"], r"^[\d.]+$", api)))
    notes.append("The build checks every core file against WordPress.org's checksums (wp core verify-checksums).")
    return {
        "newest": newest,
        "kind": kind,
        "args": {"WP_VERSION": newest},
        "release_url": "https://wordpress.org/documentation/wordpress-version/version-%s/" % newest.replace(".", "-"),
        "notes": notes,
    }


def sqlite(pinned):
    slug = "sqlite-database-integration"
    api = "https://api.wordpress.org/plugins/info/1.2/?" + urllib.parse.urlencode(
        {"action": "plugin_information", "request[slug]": slug}
    )
    info = fetch_json(api)
    newest = release(info.get("version"), api)
    if key(newest) <= key(pinned["SQLITE_PLUGIN_VERSION"]):
        return {"newest": pinned["SQLITE_PLUGIN_VERSION"]}

    # The address in the Dockerfile, not the one the API names.
    download = "https://downloads.wordpress.org/plugin/%s.%s.zip" % (slug, newest)
    notes = ["SHA256 of %s, downloaded and hashed by bin/update-versions.py." % download]
    if info.get("requires") and info.get("tested"):
        notes.append(
            "The plugin needs WordPress %s or newer and is tested up to %s."
            % (plain(info["requires"], r"^[\d.]+$", api), plain(info["tested"], r"^[\d.]+$", api))
        )
    return {
        "newest": newest,
        "kind": "new release",
        "args": {"SQLITE_PLUGIN_VERSION": newest, "SQLITE_PLUGIN_SHA256": sha256_of(download)},
        "release_url": "https://wordpress.org/plugins/%s/#developers" % slug,
        "released": plain(str(info.get("last_updated"))[:10], r"^\d{4}-\d\d-\d\d$", api),
        "notes": notes,
    }


def wp_cli(pinned):
    # "latest" is the newest release that is neither a draft nor a pre-release.
    api = "https://api.github.com/repos/wp-cli/wp-cli/releases/latest"
    latest = fetch_json(api)
    newest = release(str(latest.get("tag_name", "")).lstrip("v"), api)
    if key(newest) <= key(pinned["WP_CLI_VERSION"]):
        return {"newest": pinned["WP_CLI_VERSION"]}

    download = "https://github.com/wp-cli/wp-cli/releases/download/v%s/wp-cli-%s.phar" % (newest, newest)
    digest = sha256_of(download)
    published = fetch(download + ".sha256").decode("ascii", "replace").split()
    if not published or published[0].lower() != digest:
        raise Problem("%s: its SHA256 is %s, but the release's .sha256 file says %s" % (download, digest, published[:1]))

    notes = ["SHA256 of %s, downloaded and hashed by bin/update-versions.py; equal to the release's .sha256 file." % download]
    if key(newest)[0] != key(pinned["WP_CLI_VERSION"])[0]:
        notes.append(
            "A new major version. The image build, the container's start and the smoke test all go through WP-CLI,"
            " so the checks on this pull request exercise it."
        )
    return {
        "newest": newest,
        "kind": "new release",
        "args": {"WP_CLI_VERSION": newest, "WP_CLI_SHA256": digest},
        "release_url": "https://github.com/wp-cli/wp-cli/releases/tag/v%s" % newest,
        "released": plain(str(latest.get("published_at"))[:10], r"^\d{4}-\d\d-\d\d$", api),
        "notes": notes,
    }


COMPONENTS = {
    # id: (name in titles, the ARG that holds the version, every ARG it owns, lookup)
    "wordpress": ("WordPress", "WP_VERSION", ("WP_VERSION",), wordpress),
    "sqlite": ("SQLite Database Integration", "SQLITE_PLUGIN_VERSION", ("SQLITE_PLUGIN_VERSION", "SQLITE_PLUGIN_SHA256"), sqlite),
    "wp-cli": ("WP-CLI", "WP_CLI_VERSION", ("WP_CLI_VERSION", "WP_CLI_SHA256"), wp_cli),
}


# --- the Dockerfile -----------------------------------------------------------

def arg_line(name):
    return re.compile(r"^ARG %s=(\S*)[ \t]*$" % re.escape(name), re.MULTILINE)


def read_args(text, names):
    values = {}
    for name in names:
        found = arg_line(name).findall(text)
        if len(found) != 1:
            raise Problem("the Dockerfile should have exactly one line 'ARG %s=...', found %d" % (name, len(found)))
        values[name] = found[0]
    return values


def rewrite(text, args):
    for name, value in args.items():
        text, count = arg_line(name).subn("ARG %s=%s" % (name, value), text)
        if count != 1:
            raise Problem("could not rewrite ARG %s" % name)
    return text


def other_mentions(version, dockerfile):
    """Lines outside the Dockerfile that name the version, as 'file:line: text'."""
    word = re.compile(r"(?<![\w.])%s(?![\w.])" % re.escape(version))
    hits = []
    for start in ALSO_SEARCHED:
        start = os.path.join(ROOT, start)
        files = [start] if os.path.isfile(start) else [
            os.path.join(folder, name) for folder, _, names in os.walk(start) for name in sorted(names)
        ]
        for path in files:
            if os.path.abspath(path) in (os.path.abspath(dockerfile), os.path.abspath(__file__)):
                continue
            if os.path.getsize(path) > 1_000_000:
                continue
            try:
                with open(path, encoding="utf-8") as handle:
                    lines = handle.read().splitlines()
            except (UnicodeDecodeError, OSError):
                continue  # not a text file
            for number, line in enumerate(lines, 1):
                if word.search(line):
                    hits.append("%s:%d: %s" % (os.path.relpath(path, ROOT), number, line.strip()[:120]))
    return hits


def look(component, text, dockerfile):
    """Everything known about one component, as a dictionary (the --json shape)."""
    name, version_arg, args, lookup = COMPONENTS[component]
    pinned = read_args(text, args)
    release(pinned[version_arg], "ARG %s in the Dockerfile" % version_arg)
    found = lookup(pinned)
    result = {
        "component": component,
        "name": name,
        "pinned": pinned[version_arg],
        "newest": found["newest"],
        "update": found["newest"] != pinned[version_arg],
    }
    if result["update"]:
        result.update(
            kind=found["kind"],
            args=found["args"],
            release_url=found["release_url"],
            released=found.get("released"),
            notes=found.get("notes", []),
            branch="update/%s-%s" % (component, found["newest"]),
            title="Update %s from %s to %s" % (name, pinned[version_arg], found["newest"]),
            also_named_in=other_mentions(pinned[version_arg], dockerfile),
        )
    return result


def changed_lines(before, after, dockerfile):
    diff = difflib.unified_diff(
        before.splitlines(), after.splitlines(), "a/" + dockerfile, "b/" + dockerfile, lineterm="", n=0
    )
    return [line for line in diff if not line.startswith("@@")]


def main():
    parser = argparse.ArgumentParser(description="Compare the versions pinned in the Dockerfile with the newest releases.")
    parser.add_argument("--json", action="store_true", help="print the result as JSON")
    parser.add_argument("--apply", metavar="COMPONENT", choices=sorted(COMPONENTS), help="rewrite the Dockerfile for one component")
    parser.add_argument("--dockerfile", default=os.path.join(ROOT, "Dockerfile"), help="the file to read and, with --apply, write")
    options = parser.parse_args()

    with open(options.dockerfile, encoding="utf-8") as handle:
        text = handle.read()
    shown = os.path.relpath(options.dockerfile, ROOT)
    if shown.startswith(".."):
        shown = options.dockerfile

    results = [look(component, text, options.dockerfile) for component in ([options.apply] if options.apply else COMPONENTS)]

    if options.apply:
        result = results[0]
        if not result["update"]:
            print("%s %s is the newest release. Nothing to change." % (result["name"], result["pinned"]))
            return 0
        after = rewrite(text, result["args"])
        with open(options.dockerfile, "w", encoding="utf-8") as handle:
            handle.write(after)
        print("%s: %s -> %s. Changed in %s:" % (result["name"], result["pinned"], result["newest"], shown))
        print("\n".join("  " + line for line in changed_lines(text, after, shown)))
        return 0

    if options.json:
        print(json.dumps(results, indent=2))
        return 0

    for result in results:
        if not result["update"]:
            print("%-28s %-8s is the newest release" % (result["name"], result["pinned"]))
            continue
        print("%-28s %-8s -> %s  (%s)" % (result["name"], result["pinned"], result["newest"], result["kind"]))
        print("    %s%s" % (result["release_url"], "  released %s" % result["released"] if result["released"] else ""))
        for note in result["notes"]:
            print("    " + note)
        print("    --apply %s would change:" % result["component"])
        for line in changed_lines(text, rewrite(text, result["args"]), shown):
            print("      " + line)
        for hit in result["also_named_in"]:
            print("    also named in %s" % hit)
    if not any(result["update"] for result in results):
        print("Nothing to update.")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Problem as problem:
        print("update-versions: %s" % problem, file=sys.stderr)
        sys.exit(1)
