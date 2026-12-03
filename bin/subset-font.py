import sys
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer
from fontTools import subset

src, out = sys.argv[1], sys.argv[2]
f = TTFont(src)
print("axes:", [(a.axisTag, a.minValue, a.defaultValue, a.maxValue) for a in f["fvar"].axes])
feats = sorted({fr.FeatureTag for fr in f["GSUB"].table.FeatureList.FeatureRecord})
print("GSUB features:", feats)
cmap = f.getBestCmap()
for cp, name in [(0x2192, "arrow"), (0x20AC, "euro"), (0xF8, "oslash"), (0xFC, "udieresis"), (0x2013, "endash"), (0x2019, "rsquo")]:
    print(f"  {name}: {'yes' if cp in cmap else 'NO'}")
# Narrow the weight axis to what the site uses; keep the full width axis.
f = instancer.instantiateVariableFont(f, {"wght": (400, 800)})
opts = subset.Options()
opts.flavor = "woff2"
opts.layout_features = ["kern", "liga", "tnum", "pnum", "rvrn", "ccmp", "locl", "mark", "mkmk"]
opts.name_IDs = [1, 2, 3, 4, 6]
opts.notdef_outline = True
opts.desubroutinize = True
sub = subset.Subsetter(opts)
unicodes = list(range(0x20, 0x7F)) + [ord(c) for c in " £©«°·»ÄÅÆÇÉÖØÜßàáâäåæçèéêëíîïñóôöøúü×"] + [0x2013, 0x2014, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2026, 0x20AC, 0x2212]
sub.populate(unicodes=[u for u in unicodes if u in cmap])
sub.subset(f)
f.flavor = "woff2"
f.save(out)
print("axes after:", [(a.axisTag, a.minValue, a.defaultValue, a.maxValue) for a in f["fvar"].axes])
h = f["hhea"]; o = f["OS/2"]; print("upm", f["head"].unitsPerEm, "ascent", h.ascent, "descent", h.descent, "lineGap", h.lineGap, "xAvg", o.xAvgCharWidth, "capH", getattr(o, "sCapHeight", None), "xH", getattr(o, "sxHeight", None))
