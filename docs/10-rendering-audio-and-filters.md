# 10 — Rendering, filters, particles, icons, and audio

This document specifies the client presentation pipeline of BYOND 516.1692:
appearance composition, map sorting and map formats, the Direct3D 9/GDI backends,
the embedded HLSL effect library, the filter and particle systems, icon data and
operations, and FMODEx-backed audio.

Primary evidence:

- Binary exports/strings in `byondwin.dll`, `byondcore.dll`, `dreamseeker.exe`
  (`docs/appendices/*.exports.tsv`, `evidence/` analysis).
- Embedded HLSL effect source extracted verbatim to
  [`evidence/hlsl-effects.txt`](evidence/hlsl-effects.txt) (17,972 bytes from
  `byondwin.dll`).
- The shipped DM reference `help/ref/info.html` in the installer, whose
  implementation details cross-check against the binary symbols and constants.
  Statements backed by both are labelled **Proven**; behavior only documented in
  the shipped reference is labelled **Shipped reference**; deductions are
  **Inferred**.

---

## 1. Client rendering stack

### 1.1 Layers of the client presentation stack

```text
DungClient / Cmsg / Cthing / Ctick  (byondcore.dll)
  ├─ receives world/map/appearance/animation state
  ├─ builds MapIconList of visible sprites
  └─ calls CIMapCtrl / Render_CIO → byondwin.dll
          ├─ Hardware path: GraphicsDriver + D3D9/D3DX9 effects, sprites, textures
          └─ Software path: SoftwareGraphicsDriver + Win32 GDI/MSIMG32
```

- **Proven (binary)**: `DungClient::Render_CIO(MapIconList*, PixBits&)` is the
  client-to-UI render callback; `MapIconList::Init`, `Lock`, `Sort`,
  `GroupPlanes`, `GroupChildrenAt`, `SetBounds`, `FillTargets`, `PurgeOOB`,
  `AddFilter`, `AddColorMatrix`, `AddParticles`, `AddMapTextLinks` are exported
  from `byondcore.dll`.
- **Proven (binary)**: `byondwin.dll` exports `GraphicsDriver`,
  `SoftwareGraphicsDriver`, `GraphicsWnd`, `GraphicsSurface`, `GraphicsText`,
  `GraphicsTextMetrics`, `IconList`, `IconInfo`, and `CIMapCtrl`.
- **Proven (binary)**: `dreamseeker.exe`'s render path calls the `byondcore`
  `_CIO` virtuals from the MFC shell; `byondwin` holds the concrete windows and
  drivers.

### 1.2 Graphics drivers and device management

| Component | Evidence | Behavior |
|---|---|---|
| `GraphicsDriver::HardwareDriverFactory(GraphicsWnd*)` | **Proven** export | Creates the hardware driver; `IsHardware()`, `GetDXErrorString()`, `GetProfile(...)`, `TransparencyChanged(int)` |
| D3D9 backend | **Proven** strings/imports | Loads `d3d9.dll` / `Direct3DCreate9` dynamically; imports `d3dx9_43.dll` (`D3DXCreateEffect`, `D3DXCreateSprite`, `D3DXCreateTexture`, `D3DXCreateFontW`, `D3DXMatrixMultiply`, `D3DXMatrixOrthoOffCenterLH`, `D3DXMatrixTransformation2D`, `D3DXVec3TransformCoordArray`) |
| `SoftwareGraphicsDriver::SoftwareDriverFactory(GraphicsWnd*, SoftwareGraphicsDriver*, int, int, CDC*, int)` | **Proven** export | GDI fallback; uses `GDI32.dll` and `MSIMG32.dll` (`AlphaBlend`, `TransparentBlt`, `GradientFill`, `StretchBlt`, DIB sections, GDI fonts) |
| Fallback trigger | **Proven** string | `Unable to render graphics in DirectX. Falling back on software (GDI) mode.`; setting `graphics-hwmode` (`.configure graphics-hwmode on|off`) |
| Device error paths | **Proven** strings | `No device`, `Unable to get adapter display mode`, `Unable to create device`, `Unable to create device (%08x)`, `Unable to create sprite`, `Unable to create temporary surface`, `Unable to reset device (D3D error %u)`, `DirectX error`, `Unable to get render data` |
| Shader diagnostics | **Proven** strings | `BYOND %u.%u shader debug:`, `shader-debug.txt`, `(shader)` |
| GDI capabilities | **Shipped reference + imports** | Hardware-only blend modes (below); software mode ignores maptext alpha below 50% and cannot show some effects |

The `graphics-hwmode` client option and the `winget(null,"hwmode")` query expose
which path is active (**Shipped reference**).

### 1.3 Sprites, icons, and text surfaces

- `IconList` / `IconInfo` maintain uploaded images for the renderer:
  `IconList::Add`, `AddStore`, `GetImage`, `GetImageList`, `GetPixBits`,
  `GetSpriteDriver`, `Hit`, `GetHotspot`, `EnableAltSizes`, `Mem` (**Proven
  exports**). `IconInfo::Store(PixBitsShared const&, PixelPoint)` stores pixel
  data plus a pixel offset (**Proven**).
- `GraphicsWnd` is the drawing surface interface: `GetIconWidth/Height`,
  `GetLogFont`, `HitCid`/`HitCidList`/`SubHitCid*` (mouse hit testing),
  `ToDisplayPoint`/`UpdateCoords` (zoom/pan mapping), `ScreenEdge`,
  `GetGridLines`, `GetMapTextHover` (**Proven**).
- `GraphicsText` adds `TextBackground`, `TextFilter`, `TextLinks`; `DMTextPrinter`
  is the shared rich-text layout engine (fonts, sizes, colors, bold/italic/
  underline/strike/blink, margins, line height, links, `\icon` images, maptext
  overflow, HTML/CSS style rules) (**Proven** exports/strings).
- `DungThemeManager::GetColor/GetBrush/GetDisabledColor/GetHighlightColors`
  supplies Windows control theme colors (**Proven**).

---

## 2. Appearance model

### 2.1 What an appearance contains

An appearance is the immutable visual record attached to every atom/image;
overlays and underlays are lists of appearances. `atom.appearance` returns a
copy; assigning it or a `/mutable_appearance` updates the full set of
appearance vars (**Shipped reference**, consistent with
`IValue`/`MapIcon`/appearance serialization fields in `byondcore`).

Appearance-visible variables (**Shipped reference**, field names also **Proven**
from `byondcore.dll` serialization strings):

```text
name, desc, suffix, gender, text, tag
icon, icon_state, dir, icon_w, icon_z
layer, plane, subplane, alpha, color, blend_mode, appearance_flags
pixel_x, pixel_y, pixel_w, pixel_z
transform
maptext, maptext_width, maptext_height, maptext_x, maptext_y
filters, particles
overlays, underlays, vis_contents, vis_flags
render_source, render_target, override
invisibility, luminosity, infra_luminosity, opacity
mouse_over_pointer, mouse_drag_pointer, mouse_drop_pointer,
mouse_drop_zone, mouse_opacity
screen_loc (copied when assigning /mutable_appearance, not by plain appearance copy)
density, dir, verbs (copied by /mutable_appearance only)
```

The core's internal appearance/serialization vocabulary includes additional
fields not exposed as ordinary DM vars: `format`, `tiles`, `tile_clip`,
`pixels`, `icons`, `is_plane`, `is_group`, `width`, `height`, `bounds`,
`unlit`, `screen_object`, `screen_edge`, `screen_x_percent`,
`screen_y_percent`, `relative_width`, `relative_height`, `overlay`, `count`,
`active_count`, `spawn`, `visual_bounds`, `content_visual_bounds`,
`physical_bounds`, `instance`, `under`, `over` (**Proven binary strings**;
their exact use is internal **Inferred**).

### 2.2 Turning an appearance into sprites

The renderer recursively expands each visible atom's appearance:

1. **Resolve the main sprite** from `icon`, `icon_state`, `dir`, movement state
   (moving vs. non-moving states have the same name, marked `M` in Dream Maker),
   and the icon state's animation frame/delay/loop/rewind metadata.
2. **Underlays** first, then the **main icon**.
3. **Maptext**, then **particles** (grouped with the main icon).
4. **Overlays** in list order; overlays may themselves contain overlays and
   underlays (recursive).
5. **Images** attached via `client.images`/output, then **`vis_contents`**
   (which are full atoms/appearances of their own, affected by `vis_flags`).
6. An `image` with `override` replaces the base icon/overlays (but not other
   images or `vis_contents`); `vis_contents` atoms with `VIS_UNDERLAY` draw
   before the parent's underlays; `VIS_HIDE` hides them; `VIS_INHERIT_ICON`,
   `VIS_INHERIT_ICON_STATE`, `VIS_INHERIT_DIR`, `VIS_INHERIT_LAYER`,
   `VIS_INHERIT_PLANE`, `VIS_INHERIT_ID` inherit parent fields.

The order and inheritance rules above are **Shipped reference** and agree with
the binary's recursive `MapIcon`/`MapIconList`/`MapIconContext` grouping model
(`GroupChildrenAt`, `GroupPlanes`, `SubSort`, `PlaneSourceBounds` — **Proven**).

### 2.3 Inheritance, KEEP_TOGETHER, and KEEP_APART

- Color, alpha, and transform are inherited by overlays/underlays/images/
  `vis_contents` and **stack**: the overlay's own value applies first, then the
  parent's inherited value (**Shipped reference**).
- `RESET_COLOR`, `RESET_ALPHA`, `RESET_TRANSFORM` stop that inheritance.
- `NO_CLIENT_COLOR` opts an icon out of `client.color` (inherited by children
  unless they specify `RESET_COLOR`).
- Filters apply only to the main icon, not to children, unless `KEEP_TOGETHER`
  is set.
- `KEEP_TOGETHER` renders the icon + underlays + overlays + maptext + particles
  + images/`vis_contents` to a temporary surface and then applies the parent's
  color, alpha, transform, and filters to the composite. Within a KT group,
  `RESET_*` is ignored.
- `KEEP_APART` opts a child out of a KT group (escaping the innermost group).
  A child on a different plane automatically acts as `KEEP_APART` (and can
  escape multiple nested KT groups).
- `PLANE_MASTER` groups every other icon on the same plane onto a temporary
  screen-sized surface; its own icon/maptext are ignored, but its color,
  transform, filters, blend mode, and `mouse_opacity` apply to the whole plane.

### 2.4 Layer, plane, subplane, and draw ordering

**Proven constants** (`appendices/dm-standard-prelude.txt`):

| Constant | Value | Meaning |
|---|---:|---|
| `FLOAT_LAYER` | -1 | Any negative layer floats with its parent |
| `AREA_LAYER` | 1 | default area layer |
| `TURF_LAYER` | 2 | default turf layer |
| `OBJ_LAYER` | 3 | default obj layer |
| `MOB_LAYER` | 4 | default mob layer |
| `FLY_LAYER` | 5 | default missile / image layer |
| `EFFECTS_LAYER` | 5000 | above normal map icons |
| `TOPDOWN_LAYER` | 10000 | topdown region in non-topdown maps |
| `BACKGROUND_LAYER` | 20000 | below everything normal |
| `FLOAT_PLANE` | -32767 | float the plane with parent |

Ordering rules (**Shipped reference**, model reflected in
`MapIconList::Sort`/`SubSort`/`GroupPlanes` **Proven**):

1. `plane` (lower first).
2. **Subplane**: HUD/screen objects sort above non-HUD objects on the same
   plane; special layers (`BACKGROUND_LAYER`, `EFFECTS_LAYER`, `TOPDOWN_LAYER`)
   participate here.
3. For `TOPDOWN_MAP`/`TILED_ICON_MAP`: `layer`; big icons draw above other
   same-layer icons; legacy micro-layers break ties (moving atoms above static
   ones). For `ISOMETRIC_MAP`/`SIDE_MAP`: physical tile position toward the
   viewer dominates and `layer` only orders within a tile.
4. Stable generation order as the final tie-breaker.

Floating layers/planes: negative layers are "unfloated" relative to the next
real layer of the parent; `FLOAT_PLANE` and values near it are resolved to the
parent's plane. A main sprite can never float. `FLOAT_LAYER` is also the normal
way to attach overlays that follow the parent's layer.

### 2.5 Map formats

**Proven constants**: `TOPDOWN_MAP=0`, `ISOMETRIC_MAP=1`, `SIDE_MAP=2`,
`TILED_ICON_MAP=32768`.

| Format | Behavior |
|---|---|
| `TOPDOWN_MAP` | Overhead tile grid; `layer` dominates ordering; `client.view` is the exact HUD tile size (extra HUD border objects can expand it) |
| `TILED_ICON_MAP` | Legacy topdown format; big icons are split/padded into `world.icon_size` tiles with states `"state x,y"` or `"x,y"`; crop/scale pad to tile multiples; default for projects compiled before 455 |
| `ISOMETRIC_MAP` | Diamond-projected tiles; tiles nearer the viewer draw over farther tiles regardless of layer; `world.icon_size` width is the tile width, height is the vertical extrusion; `pixel_x/y`, `step_x/y`, and gliding are scaled using tile width; big icons occupy a square footprint of width tiles |
| `SIDE_MAP` | 3/4 view with isometric-style nearer-over-farther sorting; foreshortened `icon_size` (e.g. `32x24`) makes `pixel_y`/`step_y` and `pixel_x`/`step_x` use the top-down virtual size (width = 32 in that example) while `pixel_w/z` and screen objects are unaffected; `client.dir` rotates orientation consistently |

`TOPDOWN_LAYER` and `EFFECTS_LAYER` are additive modes used inside isometric/
side maps; `BACKGROUND_LAYER` takes precedence over all normal layers.

### 2.6 Transforms and color

- **Transform**: a 2D affine matrix stored as `a,b,c,d,e,f`:
  `x' = a*x + b*y + c`, `y' = d*x + e*y + f`. Transform is relative to the
  **center** of the icon; it does not apply to maptext. Assigning `null` resets
  to identity; a 6-number list is accepted. **Proven** `Transform2D`/`Matrix2D`/
  `RefMatrix2D` classes in `byondcore.dll` and the `/matrix` prelude.
- **PIXEL_SCALE**: nearest-neighbor sampling instead of the default bilinear
  sampling when transforming an icon (**Shipped reference**; corresponds to
  pixel/point sampler `pSampler` in the HLSL).
- **Color/alpha**: `#RRGGBB`, `#RRGGBBAA`, or a color matrix. Alpha is 0–255
  and is both premultiplied through the shaders (see `rgbaMatrixPMPS`) and
  combines with the `alpha` var. A color with alpha also sets `alpha` when
  assigned.
- **Color matrix**: 5×5 linear transform with fixed final column, accepted as
  9–12 RGB values, 16–20 RGBA values, or 3–5 `rgb()` rows; read back as the
  full 20-list. Exact formula from the shipped reference:

```text
new_red   = r*rr + g*gr + b*br + a*ar + 255*cr
new_green = r*rg + g*gg + b*bg + a*ag + 255*cg
new_blue  = r*rb + g*gb + b*bb + a*ab + 255*cb
new_alpha = r*ra + g*ga + b*ba + a*aa + 255*ca
```

  `appendices/dm-standard-prelude.txt` defines `COLORSPACE_RGB=0`,
  `COLORSPACE_HSV=1`, `COLORSPACE_HSL=2`, `COLORSPACE_HCY=3` and
  `FILTER_COLOR_RGB/HSV/HSL/HCY=0..3` (**Proven**). The HLSL implements the
  conversions with matrices in HSV/HSL/HCY space; see §4.
- **Blend modes** (**Proven constants**):

| Value | Constant | Notes |
|---:|---|---|
| 0 | `BLEND_DEFAULT` | uses parent/main blend mode; top-level same as overlay |
| 1 | `BLEND_OVERLAY` | normal source-over |
| 2 | `BLEND_ADD` | additive |
| 3 | `BLEND_SUBTRACT` | hardware only |
| 4 | `BLEND_MULTIPLY` | hardware only; alpha of icon below masks hits |
| 5 | `BLEND_INSET_OVERLAY` | hardware only; masks by image below |

- **Appearance flags** (**Proven constants**):

| Bit | Flag | Behavior (Shipped reference) |
|---:|---|---|
| 1 | `LONG_GLIDE` | diagonal glides take same time as cardinal ones |
| 2 | `RESET_COLOR` | ignore parent color |
| 4 | `RESET_ALPHA` | ignore parent alpha |
| 8 | `RESET_TRANSFORM` | ignore parent transform |
| 16 | `NO_CLIENT_COLOR` | ignore `client.color` |
| 32 | `KEEP_TOGETHER` | composite icon + children as one unit |
| 64 | `KEEP_APART` | detach from KT parent |
| 128 | `PLANE_MASTER` | master/filter for its plane |
| 256 | `TILE_BOUND` | visibility clipped by actual tile, not sprite overhang |
| 512 | `PIXEL_SCALE` | nearest-neighbor transform sampling |
| 1024 | `PASS_MOUSE` | mouse hits pass to `render_source` target |
| 2048 | `TILE_MOVER` | always use tile-grid movement regardless of world mode |

### 2.7 `render_target` / `render_source`

- An object with `render_target="name"` is rendered into an internal temporary
  image ("slate"), with its color/transform/filters/appearance flags applied;
  if the target name begins with `*`, the object itself is not drawn into the
  scene but the slate is still available. KT groups are included when set.
- Another object with `render_source="name"` draws that slate in place of its
  own icon, anchored at the replacement object's lower-left corner, then applies
  its own color/transform/filters and still draws its own overlays/underlays/
  `vis_contents`. A target must be visible to that player and on the same map
  control; `PASS_MOUSE` forwards mouse interactions to the source.
- Binary support: `MapIconList::GetTarget(char const*)`, `FillTargets`,
  `PlaneSourceBounds`, `MapIconList` color-matrix/filter/particle arrays
  (**Proven**); behavior **Shipped reference**.

### 2.8 Maptext and HUD text

- `maptext` renders within `maptext_width` × `maptext_height` (defaults to
  `world.icon_size`; in non-topdown maps the default height is the icon width),
  offset by `maptext_x` (right) and `maptext_y` (up). `null` hides it. Maptext is
  drawn in front of the icon and grouped with it; it is not affected by
  `transform`.
- Maptext accepts the same limited HTML/CSS as normal text output plus
  `#rrggbbaa` colors; links (`<a>`) are hit-testable (`MapTextLink`,
  `MapTextLinkHover`, `MapTextLink::HitTest` — **Proven**). Left-clicking a link
  follows it and also fires normal mouse events.
- In software rendering, alpha below ~50% is ignored (**Shipped reference**).
- `world.map_format`/map `text-mode` can switch a map control to text tiles:
  each atom's `text` string (default first letter of `name`) is drawn; multiple
  characters animate as a text movie at 10 frames/sec; HTML `<font color/bgcolor>`
  changes colors (**Shipped reference**).
- `client.RenderIcon()` / `graphics.DMTextPrinter` / `DungRichText` support
  server-side icon and text rendering; `MapTextMetrics` measures wrapped
  maptext; `MapTextLink` stores link hit boxes.

### 2.9 HUD / screen objects (`client.screen`, `screen_loc`)

Objects in `client.screen` are HUD/screen objects and sort above map objects on
the same plane (except special layers). `screen_loc` syntax (**Shipped
reference**):

```text
"x,y"                    tile coordinates (southwest = 1,1)
"x:px,y:py"              tile + pixel offsets
"x1,y1 to x2,y2"         fill a rectangular tile range (object repeated)
"3,NORTH" / "NORTH,WEST" direction keywords; coordinate order is flexible
"CENTER", "LEFT", "RIGHT", "TOP", "BOTTOM", "MIDDLE",
"TOPLEFT", "TOPRIGHT", "BOTTOMLEFT", "BOTTOMRIGHT"
"SCREEN_SOUTHWEST", "SCREEN_EAST", ...  relative to total screen-object extent
"CENTER+2,CENTER-1"      tile/fraction/percentage offsets, e.g. "WEST+50%"
"1:16,1:16"              pixel offset after colon
```

- Coordinates outside the map view auto-create borders; a large icon spilling
  over the northeast edge expands the border unless `TILE_BOUND` is set.
- Transforms do not affect border calculation. Edge keywords (`LEFT`, `RIGHT`,
  `TOP`, `BOTTOM`, `MIDDLE`) account for icon size and align to the map-control
  edge inside any letterboxing; `CENTER` ignores icon size.
- Secondary map controls: prefix `screen_loc` with the map control ID
  (e.g. `"map2:1,1"`). `client.screen` holds all per-player images/objects;
  `client.images` is the deprecation/compat equivalent.
- Internal `screen_loc` encoding observed in binary strings and client code:
  `screen-loc=%s%s%d:%d,%d:%d` and MouseParams `%hd:%hd,%hd:%hd`
  (`tile_x:pixel_x, tile_y:pixel_y`) with `drag-`/`drop-` prefixes for grid
  drag/drop (**Proven**).

### 2.10 Animation (`animate`)

`animate()` is a server-side description of client-side interpolation
(**Shipped reference**, with `animate`, `MapIcon` pending animations and easing
constants confirmed in binary):

- Smoothly interpolated vars: `alpha`, `color`, `glide_size`,
  `infra_luminosity`, `layer`, `maptext_width/height/x/y`, `luminosity`,
  `pixel_x/y/w/z`, `transform`. Immediately changed: `dir`, `icon`,
  `icon_state`, `invisibility`, `maptext`, `suffix`.
- Arguments: vars or `appearance=`/`mutable_appearance`, `time` in 0.1 s,
  `loop` (-1 forever), `easing`, `flags`, `delay` (may be negative), `tag`
  (named parallel sequence; implies `ANIMATION_PARALLEL`), `command` (client
  command at step end; `[[*]]` expands to object ref), `space` (color space for
  non-matrix colors).
- Easing constants (**Proven from prelude**): `LINEAR_EASING=0`,
  `SINE_EASING=1`, `CIRCULAR_EASING=2`, `CUBIC_EASING=3`, `BOUNCE_EASING=4`,
  `ELASTIC_EASING=5`, `BACK_EASING=6`, `QUAD_EASING=7`, `JUMP_EASING=8`,
  combined with `EASE_IN=64`, `EASE_OUT=128`.
- Animation flags (**Proven**): `ANIMATION_END_NOW=1`,
  `ANIMATION_LINEAR_TRANSFORM=2`, `ANIMATION_PARALLEL=4`,
  `ANIMATION_SLICE=8`, `ANIMATION_END_LOOP=16`, `ANIMATION_RELATIVE=256`,
  `ANIMATION_CONTINUE=512`.
- **Proven** server-side filter interpolation support:
  `FilterBase::Interpolate`, `FilterBase::Compare`, `FilterBase::CompareBits`,
  `FilterChain::FindMatch`, `FilterChain::CompareAll`; filters attached to an
  atom can be animated, abstract filters from `filter()` cannot. `MapIconList`
  carries pending animations and the server sends them as a batch
  (`Send pending animations` in the server tick labels).

---

## 3. Filter effects

### 3.1 Filter model

- `atom.filters` is an ordered list of at most one filter per name; accepts a
  single filter, a list, or `null` (clear). A nonexistent/abstract filter from
  `filter(type=..., ...)` is copied when attached. `filters["name"]` accesses
  named filters; adding the same name replaces the old one; `filters -= "name"`
  removes it.
- Filter vars accepted by the compiler (dummy `/dm_filter` in prelude,
  **Proven**): `x, y, size, offset, color, alpha, flags, repeat, falloff, radius,
  space, icon, render_source`; filter type and parameter names are listed in
  `byondcore.dll` strings (`type, size, threshold, offset, radius, flags, space,
  repeat, density, render_source, falloff, factor`).
- Runtime classes (**Proven exports**): `FilterBase`, `FilterChain`,
  `SharedFilter`, `ColorMatrix`, `ColorGradient`, `ColorGradientStop`,
  `MapIconList::AddFilter/AddColorMatrix`.
- `FilterChain::Overflow(PixelBounds&)` expands the sprite bounds for filters
  that draw beyond the source rectangle (**Proven**).
- `KEEP_TOGETHER` atoms apply filters after compositing; filters also affect
  their maptext. Only the **alpha** filter is documented as altering mouse-hit
  testing; the **layer** filter is strictly visual (Shipped reference).

### 3.2 Supported filter types and parameters

All entries are **Shipped reference**, cross-checked with filter names in
`byondcore.dll`/`byondwin.dll` strings. Defaults are listed where specified.

| Type | Parameters (default) | Effect |
|---|---|---|
| `blur` | `size` (1) | Gaussian blur |
| `motion_blur` | `x` (0), `y` (0) | Gaussian blur in one direction; size = `sqrt(x²+y²)` |
| `radial_blur` | `x,y` center (0,0), `size` (0.01), `offset` (0) | Zoom-like radial blur; offset radius unblurred |
| `angular_blur` | `x,y` center (0,0), `size` (1), `offset` (0) | Spin-like circular blur |
| `outline` | `size` (1), `color` (black), `flags` (0) | Outline / alpha dilation; flags `OUTLINE_SHARP=1`, `OUTLINE_SQUARE=2` |
| `drop_shadow` | `x` (1), `y` (-1), `size` (1), `offset` (0), `color` (50% black) | Outline + blur underlay; negative `size` = inset shadow/inner glow |
| `bloom` | `threshold`, `size`, `offset`, `alpha` (255) | Threshold bright pixels, grow/blur, add bloom |
| `wave` | `x`, `y` direction/period, `size` (1), `offset` (phase), `flags` | Sine wave distortion; flags `WAVE_SIDEWAYS=1`, `WAVE_BOUNDED=2` |
| `ripple` | `x,y` center, `size` (1), `repeat` (2), `radius` (0), `falloff` (1), `flags` | Radial ripple; `WAVE_BOUNDED` |
| `alpha` | `x,y` (0,0), `icon`, `render_source`, `flags` | Alpha mask; flags `MASK_INVERSE=1`, `MASK_SWAP=2` |
| `displace` | `x,y` (0,0), `size`, `icon`, `render_source`, `flags` | Displacement map; `FILTER_OVERLAY=1`, `FILTER_UNDERLAY=2` |
| `layer` | `x,y` (0,0), `icon`, `render_source`, `flags` (overlay), `color`, `transform`, `blend_mode` | Composite second image over/under |
| `color` | `color` (matrix), `space` (`FILTER_COLOR_RGB`) | Color matrix, optionally in HSV/HSL/HCY |
| `rays` | `x,y` (0,0), `size` (half tile), `color` (white), `offset` (0, repeats 1000), `density` (10), `threshold` (0.5), `factor` (0), `flags` | Noise-based radial rays; flags `0`, `FILTER_OVERLAY`, `FILTER_UNDERLAY`, both |

Additional numeric behavior from the reference:

- Up to **10 waves** can share one shader pass if they share `WAVE_BOUNDED`;
  up to **10 ripples** if they share `repeat`, `falloff`, and `flags`.
- Wave: `distortion = size * sin(2π(d - offset))`; `WAVE_SIDEWAYS` makes it
  transverse.
- Ripple: `size * sin(2πr') / (2.5 * falloff * r'^2 + 1)`,
  `r' = (radius - distance) / repeat`.
- Displacement: map red >128 pulls left, red <128 pushes right, gray 128 = no
  horizontal warp; green controls vertical similarly; transparent map pixels
  do nothing. `FILTER_OVERLAY` composites displaced image over original.
- Alpha mask multiplies image alpha by mask alpha; `MASK_SWAP` treats image as
  mask and source as mask image; `MASK_INVERSE` inverts mask alpha.

### 3.3 Embedded HLSL/Direct3D 9 effects

The complete source is preserved in
[`evidence/hlsl-effects.txt`](evidence/hlsl-effects.txt). It is a single D3DX
effect text with `Tex1`/`Tex2` textures and samplers `gSampler` (linear),
`pSampler` (point), `blurSampler`, `maskSampler` (border-clamped, zero border).
All vertex/pixel shaders compile for `vs_3_0` / `ps_3_0` (**Proven** source
strings and technique blocks).

Techniques in the effect (**Proven**):

```text
niceUpscale, distortUpscale,
colorMatrix, colorMatrixPM, colorMatrixPMlinear,
outline, outlineSharp, outlineInv, outlineInvSharp,
blur, invblur, wave, ripple,
alpha_mask, alpha_imask,
displace, displacePM, displaceOverlay, displaceOverlayPM,
hsvaMatrixPM, hslaMatrixPM, hcyaMatrixPM,
radial_blur, angular_blur, rays,
rgbThreshold, spreadout
```

| Technique / pixel shader | Implementation details (Proven from HLSL) |
|---|---|
| `rgbaMatrixPS` | `c = saturate(tex2D(pSampler, uv) * mulMatrix + addVector)` |
| `rgbaMatrixPMPS` | unpremultiplies (`rgb *= 1/a`), applies matrix/offset, saturates, re-premultiplies (`rgb *= a`) |
| `rgbaMatrixLinearPS` | same premultiplied transform using linear `gSampler` |
| `hsvaMatrixPMPS`, `hslaMatrixPMPS`, `hcyaMatrixPMPS` | RGB→HSV/HSL/HCY, premultiplied matrix, saturate, back to RGB, re-premultiply. `gray = (0.299, 0.587, 0.114)`; HSV/HSL/HCY conversion helpers are explicit in the source |
| `OutlineVS` | 9-tap vertex shader producing offsets at center, 4 edges, 4 diagonals using `texOffset`/`texOffsetDiag` and overflow scaling |
| `OutlinePS` | sums 9 alpha samples; overlays `(1-a)*outlineColor*saturate(sum)` |
| `OutlineSharpPS` | same but uses hard `step(0.75, sum)` |
| `OutlineInvPS` / `OutlineInvSharpPS` | inverted alpha `9 - sum` (smooth or `step(0.75)`) colored by `outlineColor` |
| `BlurPS` | weighted 1D symmetric kernel: `blurWeight[0]*center + Σ blurWeight[i]*(sample(-offset)+sample(+offset))`, up to `kernelSize` (`blurOffset[]`/`blurWeight[]` arrays of 10) |
| `InvBlurPS` | computes `1 - weighted alpha sum` and outputs `(1,1,1,a)` |
| `WavePS` | loops `kernelSize` waves; `a=(dot(r,waveDir[i])+blurOffset[i])*2π`; `t += waveDir2[i]*sin(a)`; samples `blurSampler` |
| `RipplePS` | loops ripples; `rel=pix-waveDir[i]`; `r=max(blurOffset[i]-len(rel)/waveDir2[i].x,0)`; offset accumulates `sin(2πr)*normalize(rel)*blurWeight[i]/(waveDir2[i].y*r²+1)` |
| `AlphaMaskPS` | `c * mask.a * InRange(maskCoord)` |
| `AlphaMaskInvPS` | `c * (1 - mask.a * InRange)` |
| `DisplacePS` / `DisplacePSPM` | samples mask, computes offset `((m.xy - 1)*2.00787 + 1)*m.a` (or premultiplied variant) and samples image at displaced UV; `DisplaceOverlay*` composites `c*(1-o.a)+o` |
| `RadialBlurPS` | kernel offsets along vector from blur center, with `blurRadius` dead zone |
| `AngularBlurPS` | kernel offsets tangent to circle around center |
| `RaysPS` | polar-angle 2D hash noise repeated by `period` and `time=offset` (`rep=(period,1000)`), threshold/factor/falloff shaping, outputs `addVector * s` |
| `rgbThresholdPS` | unpremultiplies, subtracts threshold `addVector`, outputs original pixel if any channel remains else zero |
| `spreadoutPS` | sums 9 taps around center and renormalizes alpha |
| `NiceUpscalePS`, `DistortUpscalePS` | special map upscaling paths (`normal` vs `distort`); `zoom-mode=blur` uses linear sampling |

Higher-level filters are built from these passes (composite/multi-pass behavior
**Inferred** from the technique names and the shipped reference):

- `drop_shadow`: outline/grow (`outline`/`spreadout`) + `blur`, composited under
  the source.
- `bloom`: `rgbThreshold` to isolate bright pixels, outline/spread (offset),
  `blur`, then additive composite with `alpha` control.
- `displace` / `alpha` / `layer`: mask/displacement source is either `icon` or a
  live `render_source` slate (two-texture `maskSampler` + `Tex2`).
- Filter chains are applied in list order and can share intermediate targets;
  `FilterChain::FindMatch` / `SharedFilter` deduplicate identical chains.

---

## 4. Particles and generators

### 4.1 `/particles` datum

Particle simulation runs **entirely on the client** (`particles` is sent as
part of an appearance; client `MapIconList::AddParticles/GetParticles/
UseParticles` and `Particle`/`ParticleSetData`/`ColorGradient` classes are
**Proven** exports). Ticks are standard 0.1 s BYOND ticks.

Defaults and variable semantics from the embedded prelude and shipped reference
(**Proven** defaults, **Shipped reference** behavior):

| Scope | Variable | Default / type | Meaning |
|---|---|---|---|
| set | `width`, `height` | 100, 100 | particle image size in pixels |
| set | `spawning` | 1 | new particles per tick (fractional allowed) |
| set | `count` | 100 | maximum active particles |
| set | `bound1`, `bound2` | -1000, 1000 (vectors) | kill bounds of x,y,z space |
| set | `gravity` | vector | constant acceleration per squared tick |
| set | `gradient` | color gradient | color interpolation |
| set | `transform` | matrix/list | 2D/3D/projection transform |
| spawn | `lifespan` | number (ticks) | max life |
| spawn | `fade`, `fadein` | ticks | fade-out at end / fade-in at start |
| spawn | `position`, `velocity` | number/vector/generator | starting x,y,z and velocity |
| spawn | `color`, `color_change` | number/color | starting color or gradient index; per-tick index change |
| spawn | `icon`, `icon_state` | icon/string or weighted list | particle sprite (none = dot) |
| spawn | `scale`, `grow` | 2D vector / number | starting scale and per-tick scale delta |
| spawn | `rotation`, `spin` | number | clockwise angle and delta |
| spawn | `friction` | 0..1 | velocity/drift shed per tick (0.3 = 30%) |
| per-tick | `drift` | vector/generator | added acceleration each tick |

- `icon` and `icon_state` accept a value or weighted associative list (e.g.
  `list('confetti.dmi'=5, 'coin.dmi'=1)`); they cannot be generators. All other
  spawn/per-tick fields accept a constant, vector/list, or `/generator`.
- Changing a particle var affects future particles; assigning a new vector/
  gradient/matrix is required for changes to take effect (mutating elements in
  place is not propagated).
- Multiple movables can share a particle datum; each spawns an independent
  stream. `.add-particles <ref> <count>` spawns a batch immediately; negative
  count absorbs ordinary spawns.
- Internal names `Particle`, `ParticleColor`, `ParticleSetData`, `ColorGradient`,
  `ColorGradientStop`, `MapIconList::AddParticles`, `GetParticles`,
  `UseParticles` are **Proven**; `Particle::Cleanup`, `Particle::SetGradient`,
  `ColorGradient::Add/Interpolate` are exported.

### 4.2 Generators

`/generator` wraps an opaque `_binobj`; operators `+ - * /` (binary and unary),
compound assignments `+= -= *= /=`, `Turn()`, and `operator_turn` return new
generators or mutate in place (**Proven prelude**). RNG distribution constants
(**Proven**): `UNIFORM_RAND=0`, `NORMAL_RAND=1`, `LINEAR_RAND=2`,
`SQUARE_RAND=3`.

Generator types (**Shipped reference**, string names also present in
`byondcore` errors `unknown generator type %s`, `vector must have 2-3 values`):

| Type | Result | Description |
|---|---|---|
| `num` | number | random number between A and B |
| `vector` | vector | random point on line A–B |
| `box` | vector | random point in box A–B |
| `color` | color string/matrix | interpolation between A and B (matrix if either is matrix) |
| `circle` | 2D vector | ring radius A–B centered at 0,0 |
| `sphere` | 3D vector | spherical shell radius A–B |
| `square` | 2D vector | square shell side A*2–B*2 centered at 0,0 |
| `cube` | 3D vector | cube shell side A*2–B*2 centered at 0,0,0 |

Generators can also be used from DM code via `Rand()`; older worlds before
`/vector` exist returned lists for vector generators (**Shipped reference**).

### 4.3 Color gradients

A gradient is a list alternating position numbers (default range 0..1) and
colors, with optional strings `"loop"` and `"space"=<color space>` (**Shipped
reference**). Missing colors/numbers are filled from neighbors; duplicate
positions make a hard color step; endpoints default to 0 and 1; `"loop"` wraps
outside values. `ColorGradient::Add` and `ColorGradient::Interpolate(float)`
are **Proven** exports; interpolation returns an RGBA color.

### 4.4 Particle projection matrices

Particle coordinates include z and the set's `transform` may be:

- a 2D `/matrix` (affine 2D),
- a 3×4 row-major list of 12 numbers (`xx,xy,xz, yx,yy,yz, zx,zy,zz, cx,cy,cz`),
- a full 4×4 homogeneous matrix of 16 numbers (`xx..xw, yx..yw, zx..zw, wx..ww`)
  where `w'` divides x/y/z to produce perspective; z should stay within about
  -100..100. Default particle transform is identity. This is **Shipped reference**;
  exact list layout is also echoed by `byondcore` strings (`vector must have
  2-3 values`, `projection matrix`).

---

## 5. Icon data model and `/icon` operations

### 5.1 DMI structure

**Proven** strings/format markers in `byondcore.dll`:

```text
# BEGIN DMI
version = 4.0
    width = <int>
    height = <int>
state = "<name>"
    dirs = <n>
    frames = <n>
    delay = <float>[,<float>...]
    loop = <n>
    rewind = 1
    movement = 1
    hotspot = <x>,<y>,<frame>
Description
Comment
# END DMI
```

- Supported DMI versions: v4 and v3 (v3 conversion path/strings); `DMIcon`
  exports `AllocateGraphics`, `HashFrames`, `convertNative`, `numTiles`,
  `tileWidth/Height`, `widthInTiles/heightInTiles`, `insert`, `remove`, `sort`,
  `EstimateMemory`, `SaveMemory`, refcount methods. `DMGraphic` holds a frame
  (`init(width,height,type,count)`, `resize`, `sort`, `AllocateFrames`).
- Pixel formats use `PixBits`/`PixBitsShared`/`RefPixBits` RGBA buffers with
  bounds, hash, resize, copy; `ColRGBA`/`ColHSVA`/`ColHSLA`/`ColHCYA` color
  structs exist for color-space conversion (**Proven**).
- Image codecs (PNG/JPEG/GIF/BMP) live in `byondext.dll`; DMI is the native
  state/frame container with metadata (dirs, frames, delays, loop, rewind,
  movement, hotspot).
- Tiled mode (`TILED_ICON_MAP`) splits/pads large states into tile-sized
  `"state x,y"`/`"x,y"` states and a thumbnail; other formats draw native-size
  icons with `pixel_x/y/w/z` offsets.

### 5.2 Icon transformation and drawing ops

`/icon` prelude (**Proven**, `appendices/dm-standard-prelude.txt`) dispatches to
private builtins `_dm_icon_*`:

| Method | Builtin / behavior |
|---|---|
| `new/icon(file,state,dir,frame,moving)` | `_dm_new_icon`; loads all or a selected state/dir/frame/moving variant |
| `IconStates(mode)` | `icon_states(icon, mode)` |
| `Turn(angle, antialias)` | `_dm_turn_icon`; optional antialias |
| `Flip(dir)` | `_dm_flip_icon`; mirror across horizontal/vertical/diagonal axis |
| `Shift(dir, offset, wrap)` | `_dm_shift_icon` |
| `SetIntensity(r,g,b)` | `_dm_icon_intensity` (single value or per-channel) |
| `Blend(icon, f, x, y)` | `_dm_icon_blend`; blend ops `ICON_ADD=0`, `ICON_SUBTRACT=1`, `ICON_MULTIPLY=2`, `ICON_OVERLAY=3`, `ICON_AND=4`, `ICON_OR=5`, `ICON_UNDERLAY=6` |
| `SwapColor(old,new)` | `_dm_icon_swap_color` |
| `DrawBox(color,x1,y1,x2,y2)` | `_dm_icon_draw_box` |
| `Insert(new_icon,state,dir,frame,moving,delay)` | `_dm_icon_insert`; positive delay disables rewind, negative enables; max 16 new frames per insert check |
| `MapColors(...)` | `_dm_icon_map_colors`; 12-number RGB, color-replacement RGB, 16-20 number RGBA forms |
| `Scale(x,y)`, `Crop(...)`, `GetPixel(...)`, `Width()`, `Height()`, `Size()` | `_dm_icon_scale`, `_dm_icon_crop`, `_dm_icon_getpixel`, `_dm_icon_size` modes 1/2/3 |
| `RscFile()`, `operator:=` | resource conversion / copy |

Blend semantics from the shipped reference: `ICON_ADD/SUBTRACT/MULTIPLY/AND`
OR transparent regions together; `ICON_OVERLAY`/`UNDERLAY` let the original show
through transparent pixels of the top; `ICON_OR` ANDs transparency and adds
solid pixels. Coordinates are 1-based with `(1,1)` lower-left. `MapColors` costs
note: prefer atom `color`/`transform` over destructive icon ops (binary also
keeps `DMIcon` memory/save estimates).

### 5.3 Image/mutable appearance objects

- `/image`: visually attached to `loc` atom (not contained); per-player
  visibility by outputting to a client; `override` replaces base icon/overlays.
  Vars match appearance vars plus `loc`, `x,y,z`, `tag`, `parent_type`, `type`.
- `/mutable_appearance`: inherits `/image` for convenience; mutating many vars
  avoids repeated immutable-appearance allocation; assigning to
  `atom.appearance` snapshots it into an immutable appearance.
- `appearance` reads are copies, not references (except mutable appearance
  editing), so modifying a returned list must be reassigned.

---

## 6. Audio

### 6.1 Architecture and codecs

- **Server/core (`byondcore.dll`)**: `/sound` datum, sound serialization and
  spatial projection. **Proven exports**: `Sound::Sound`, `Copy`,
  `SetProjection(float const*)`, `ApplyProjection(CartesianPoint)`,
  `DungClient::LookupSound(unsigned long)`,
  `DungClient::SoundQuery_CIO(DMArray<SoundChannelInfo>&)`.
- **Client (`dreamseeker.exe`)**: dynamically loads `fmodex.dll` and resolves
  FMODEx C++ methods by name (strings show `FMOD_System_Create` plus mangled
  method names). **Proven FMOD API surface used**:
  - system: `init`, `update`, `release`, `setSoftwareChannels`,
    `set3DSettings`, `set3DListenerAttributes`, `setReverbProperties`,
    `createSound`, `createDSPByType`, `lockDSP`/`unlockDSP`;
  - sound/channel: `playSound`, `getMasterChannelGroup`, `createSound`,
    `getLength`, `stop`, `setPaused`, `getPaused`, `setVolume`, `setFrequency`,
    `getFrequency`, `setPan`, `setMute`, `setPriority`, `setPosition`,
    `getPosition`, `setReverbProperties`, `setCallback`, `set3DAttributes`,
    `set3DMinMaxDistance`, `set3DPanLevel`, `addDSP`, `isPlaying`,
    `getCurrentSound`, `setMode`;
  - channel group: `setVolume`, `setPitch`, `setPaused`, `setMute`, `stop`;
  - DSP: `release`, `remove`, `setParameter`.
- **Decoding**: `byondext.dll` supplies Ogg/Vorbis (`vorbis_*`); Windows codecs
  handle MIDI/module/other formats. **Proven** supported extension lists in
  `byondcore` cache classifier: `.mid/.midi/.mod/.s3m/.xm/.it/.oxm` (music),
  `.wav/.ogg/.raw/.wma/.aiff/.mp3`; **Shipped reference** matches these plus
  `.oxm`.
- A sound file list (`sound.file = list(...)`) selects the first compatible
  format for the client (useful for e.g. Ogg vs MP3) (**Shipped reference**).
- Client resource registration: `Cthing.cpp` logs `Failed to register sound %u`;
  `ByondSound` resource IDs are resolved via `DungClient::LookupSound`.

### 6.2 `/sound` datum

**Proven prelude vars/defaults** (see `appendices/dm-standard-prelude.txt`):

```text
file, repeat, wait, channel, volume=100, frequency=0, pan=0,
priority=0, status=0, environment=-1, echo, x=0, y=0, z=0,
falloff=1, offset=null, pitch, params, len=0, atom, transform
```

`new/sound(file, repeat, wait, channel, volume=100)` stores a list as-is or
calls `fcopy_rsc(file)`; `operator:=` deep-copies list vars; `RscFile()`
returns the resource. Semantics (**Shipped reference**):

- `repeat`: 0 once, 1 repeat, 2 forward/backward.
- `wait`: 1 queues after other sounds on same channel.
- `channel`: 0 = auto (will not conflict with explicitly numbered channels);
  1–1024 explicit channel. Null sound on channel 0 updates all channels.
- `volume`: 0–100. `pan`: -100 left .. 100 right.
- `frequency`: -100..100 playback-rate multiplier (0/1 normal; negative
  reverses); outside that range = absolute Hz sample rate. `pitch`: pitch
  multiplier independent of speed (DSP chain supports 0.5–2 per filter, up to
  three stacked → 0.125–8).
- `offset`: start time in seconds; also updated in updates/SoundQuery.
- `len`: filled by `SoundQuery` (duration in seconds at current frequency).
- `priority`: 0–255; higher priorities steal channels from lower.
- `params`: associative list/parameter string with client actions `on-end` and
  `on-preempt` (commands run when sound ends/preempted).
- `status` flags (**Proven**): `SOUND_MUTE=1`, `SOUND_PAUSED=2`,
  `SOUND_STREAM=4`, `SOUND_UPDATE=16`. `SOUND_UPDATE` modifies the currently
  playing sound on a specified channel; mute/pause with update keep playback
  state. Streams use less memory but cannot play multiple times or reverse; the
  flag is only meaningful on first play in normal vs 3D mode.

### 6.3 3D sound, reverb, and per-sound echo

- Coordinates: +x right, +y up, +z ahead of the listener. `falloff` sets the
  distance inside which volume is constant, then attenuates. All x/y/z zero
  and no `environment`/`atom` means non-3D (music/UI).
- `atom`: links a sound to a visible atom; the atom's relative tile coordinates
  from the virtual eye are transformed by `transform` and added to x/y/z in real
  time on the client. The atom must remain in server visual range. Setting
  `atom` makes the sound 3D even with zero x/y/z.
- `transform`: 9-element row-major 3×3 list:
  `[xx xy xz; yx yy yz; cx cy cz]`, default identity `1,0,0, 0,1,0, 0,0,0`;
  `[x y 1] * M = [x' y' z']` (the prelude comment calls it a "4x4 projection
  matrix" but the reference and `.sound` command define a 9-number 3×3 matrix —
  **Proven inconsistency in the prelude comment**).
- `environment`: numeric EAX2 preset 0–25 (generic, padded cell, room, bathroom,
  living room, stone room, auditorium, concert hall, cave, arena, hangar,
  carpeted hallway, hallway, stone corridor, alley, forest, city, mountains,
  quarry, plain, parking lot, sewer pipe, underwater, drugged, dizzy,
  psychotic) or a custom 23-element reverb property list; `-1` = unchanged,
  `< -1` turns environment off (since 515). Only 3D sounds react.
- `echo`: per-sound 18-element EAX2 property list (direct/room/obstruction/
  occlusion/exclusion/direct-HF/LF ratios/outside-volume/doppler/rolloff/air
  absorption/flags); null/non-numeric entries use defaults.
- Binary `Sound::SetProjection` and `ApplyProjection` match the client-side
  transformed position model (**Proven**).

### 6.4 Client `.sound` command and `SoundQuery`

- `.sound file options` / `.sound none options` plays, stops, or updates a sound
  entirely on the client, avoiding server round-trip for click sounds. Options
  observed in `dreamseeker.exe` strings and shipped reference: `update`,
  `channel=N`, `volume=N`, `mute[=T]` (implies update), `pause[=T]` (implies
  update), `wait`, `repeat[=T|once|infinite|rewind]`, `falloff=N`, `x/y/z=N`,
  `atom=ref`, `transform=list` (up to 9 numbers), `stop`. File may be `none`/`-`
  when updating/stopping. Errors from strings: `Invalid sound file:`,
  `Invalid sound reference:`, `Invalid parameter:`.
- Config option `.configure sound on|off` toggles client audio globally
  (**Shipped reference**; `winget(null,"sound")` queries it).
- `client.SoundQuery()` returns a list of `/sound` datums for playing sounds
  with `file`, `channel` (if explicitly set), `repeat`, `status` (currently only
  `SOUND_PAUSED`), `offset`, `len`, and `wait` (queued duration; not channel 0)
  (**Shipped reference**; binary `DungClient::SoundQuery_CIO` returns
  `DMArray<SoundChannelInfo>`).
- Sound atom var `len` is marked "only used by client.SoundQuery() for now" in
  the prelude; `LookupSound` + `SoundQuery_CIO` confirm the callback path.

---

## 7. Evidence and limitations

- **Proven**: all exported class/method names, constant values, DMI/DMI format
  strings, filter/particle field names, FMODEx method list, full HLSL effect
  text, default shader techniques, sound flags/channel/EAX option names.
- **Verified against shipped reference**: appearance inheritance/composition
  rules, map formats, screen_loc grammar, filter parameter semantics and
  equations, particle/generator/color-gradient behavior, sound field semantics
  and EAX table.
- **Inferred**: exact pass composition for multi-pass `drop_shadow`/`bloom` from
  individual technique names; exact runtime dispatch from specific filter type
  strings to techniques (shader building blocks are proven, composition order
  inferred). Exact software-mode fallback rendering of every hardware-only
  effect is not traced; only documented limitations and GDI/D3D driver
  separation are proven.
