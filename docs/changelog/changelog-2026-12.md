# Changelog - December 2026

## OL-2612-001 - December 3rd, 2026 - feat(snow): opacity slider, and flakes take their color only from the designer

The default snow could be too harsh on stream, and picking a color with transparency in the designer
did not do what it said: the snow renderer read colors through three.js, which throws alpha away, and
an 8-digit hex fell back to white. Now the designer is the only place a flake gets its color, any
transparency picked there shows as picked, and a new Opacity slider fades the whole snowfall on top.

- **Colors keep their alpha.** The renderer lets the browser's own canvas read the color, so hex with
  alpha digits, `rgba()`, `hsla()` and anything typed into the field read as CSS reads them. The two
  gradient colors are mixed premultiplied, as CSS does, so fading into a transparent second color
  fades out instead of darkening.
- **No color, no snow.** New installs start with both flake colors empty, and the renderer has no
  white of its own to fall back to. Picking a look or a color in the designer starts the snowfall.
- **Opacity slider** (0 to 100, default 100) in the designer's Flakes group and every look. It is
  plain CSS opacity on the snow, so it stacks with the colors' own transparency.
- **Existing installs are upgraded** by a migration, on the palette move's rule: only an overlay whose
  stylesheet is still exactly what shipped on November 27th gets the opacity line and the slider.
  Their flake colors are left exactly as they are. A hand-edited one is logged and left alone; its
  owner reinstalls to get the slider.
