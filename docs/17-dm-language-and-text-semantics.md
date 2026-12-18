# 17 — DM language semantics: numbers, operators, arguments, and text formatting

This document fills in language-level behavior not already covered by
[`12-gameplay-runtime-behavior.md`](12-gameplay-runtime-behavior.md): numeric
precision, operator overloading and path operators, procedure/verb argument
rules, input types, strings/text formatting, HTML/CSS support, and named
color/color-space semantics.

Evidence: shipped reference `help/ref/info.html` (numbers, operators, arguments,
verb arguments, text/macros/tags, CSS, HTML colors, color space), cross-checked
against the embedded prelude, built-in name table, and binary strings where
noted. Labels: **Proven** (prelude/strings) and **Shipped reference**.

---

## 1. Numeric model

**Shipped reference** (`/{notes}/numbers`), consistent with binary
`CByondValue` (`float num`, 4 bytes, doc 08):

- All DM numbers are **IEEE-754 single-precision 32-bit floats**.
- Exact integer range: `-16,777,216` to `16,777,216` (`±2^24`). Non-integer
  magnitudes from about `2^-126` to `2^127`.
- Only binary fractions (denominators powers of 2) are exact; decimal values
  like `0.1` round, repeated additions accumulate error, and adding tiny
  numbers to large ones loses precision. At least 6 decimal digits / exactly
  24 bits of precision.
- Division by zero / invalid sqrt/arcsin/log/pow produce runtime error strings
  in `byondcore` (`attempted division by zero`, `invalid square root`,
  `invalid arcsin`, `invalid arccos`, `log(%g) is not computable`,
  `illegal: %g ** %g`, `positive number expected`).
- Special float values `NaN`/`Infinity` exist at runtime (JSON encodes them as
  `{"__number__":"NaN"}`/`Infinity`; `isnan`/`isinf` builtins; `ByondValue_GetNum`
  returns NaN for non-numeric).
- `rgb(r,g,b[,a])` accepts numeric channels/alpha; `rgb2num` converts color to
  components; color names and `#RGB`/`#RRGGBB`/`#RRGGBBAA` formats are accepted
  (doc 17 §6).

---

## 2. Operators and overloading

### 2.1 Operators without overloading

**Shipped reference** (`/operator/overload`):

- `=` — direct assignment; cannot overload; `:=` is available for overloadable
  copy/convert operations on custom datums.
- `!`, `&&`, `||`, `&&=`, `||=`, `?` — logical/ternary cannot be overloaded.
- `==`, `!=` — direct equality; cannot overload. Use equivalence `~=` / `~!`
  for overloadable comparison.
- `.` and `:` path operators cannot be overloaded.

### 2.2 Overloadable operators and proc names

Overloaded proc names are `operator` immediately followed by the operator
symbol (e.g. `operator+`). For a binary operator, `A op B` invokes
`A.operator<op>(B)` when defined on `A` and returns its result.

| Operator | Proc | Notes |
|---|---|---|
| `A + B` | `operator+(B)` | arithmetic/binary |
| `A - B` | `operator-(B)` | |
| `-A` | `operator-()` | unary negation uses same proc with no args |
| `A * B` | `operator*(B)` | |
| `A / B` | `operator/(B)` | |
| `A % B` | `operator%(B)` | |
| `A %% B` | `operator%%(B)` | |
| `A ** B` | `operator**(B)` | `A**2` / `A**-1` may be optimized to `A*A` / `1/A` |
| `A | B` | `operator\|(B)` | |
| `A & B` | `operator&(B)` | |
| `A ^ B` | `operator^(B)` | |
| `~A` | `operator~()` | |
| `A << B` (shift) | `operator<<(B)` | bit shift |
| `A >> B` (shift) | `operator>>(B)` | bit shift |
| `A << B` (output) | `operator<<(B,A,window?)` | ignores return value; output route splits non-client recipients into clients and re-checks overload; `..()` falls back |
| `A >> B` (input) | `operator>>(null,A)` | return value assigned to `B`; `..()` falls back |
| `A ~= B` | `operator~=(B)` | equivalence; similar comparison `~!` can fall back to `!(~=)` |
| `A ~! B` | `operator~!(B)` | |
| `A < B`, `>=`, `>`, `<=` | `operator<`, `operator>=`, `operator>`, `operator<=` | paired fallbacks via negation |
| `A <=> B` | `operator<=>(B)` | three-way comparison |
| `A += B` | `operator+=(B)` | assignment with side effects; return value (default `src`) becomes new `A`; if missing, `A = A + B` fallback may replace datum |
| `A -= B` | `operator-=(B)` | prelude `/generator` defines `proc/operator-=(a)`; the shipped HTML table has a typo showing `operator--(B)` |
| `A *= B`, `/=`, `%=`, `%%=`, `|=`, `&=`, `^=`, `<<=`, `>>=` | corresponding `operator*=` etc. | |
| `A := B` | `operator:=(B)` | explicit copy/convert assignment |
| `++A`, `A++` | `operator++()` / `operator++(1)` | postfix with unused result may call no-arg form |
| `--A`, `A--` | `operator--()` / `operator--(1)` | |
| `A[i]` | `operator[](i)` | read list/index value |
| `A[i] = B` | `operator[]=(i, B)` | write; ignores return value |
| `turn(A, B)` | `operator_turn(B)` | |
| `"[A]"` | `operator""()` | custom text conversion for string embedding/json_encode/many contexts; not used for direct atom output to client/skin controls or input() prompt lists; exceptions escape try/catch into `world.Error()` |

- Overloaded operator procs **cannot sleep**; they behave as if `waitfor=0`.
- Missing overloads generally produce a runtime error when the engine tries
  the operator on a datum.
- Comparison pairs (`~=`/`~!`, `<`/`>=`, `>`/`<=`) need only one defined;
  assignment-with-side-effect falls back to binary op + assignment if not
  defined.

### 2.3 Path, null, list, and index operators (from built-in tables)

- `.` / `:` / `::` / `?.` / `?:` / `?.` / `?:` chain and path operators;
  `::` is for static/global proc/var access (compiler errors observed for
  `::` misuse: `:: operator is read-only except for static vars`,
  `%s::%s() is a proc`, `%s::%s does not exist`, `static proc calls need to
  use the :: operator`).
- `[]` indexing; `?[]` null-safe indexing (returns null if object null).
- `in`, `to`, `&`, `|`, `^`, `~`, `~=`, `~!`, `<=>`, `&&=`, `||=`, `%%`,
  `%%=`, `**` are in the compiler builtin operator table (`dm-builtins.md`).
- List operators (`+`, `+=`, `-`, `-=`, `|`, `|=`, `&`, `&=`, `^`, `^=`, `in`,
  `[]`, `?[]`) are detailed in the shipped List reference; list utility procs
  include `Add`, `Remove`, `Find`, `Copy`, `Cut`, `Splice`, `Join`, `Insert`,
  `Swap`, `Sort`, `Resize`, `Shuffle?` (built-in strings include
  `Add/Remove/Find/Copy/Cut/Repop/Splice/Join/Insert/Swap/Sort`).
- `new` / `del` / `call` / `call_ext` / `load_ext`; `del()` reference-counts
  and triggers GC; deleting an object does not call `Del()` on children
  automatically except world shutdown (`world/Del` docs).
- Pointer operator `&` and dereference/assignment `*`/`&`; compiler errors
  `& pointer operator cannot be used on a non-modifiable value`; BYONDAPI
  ReadPointer/WritePointer operates on pointer values.
- `refcount(x)`, `locate(type[,list])`, `locate(x,y,z)`, `typesof`,
  `hascall`, `nameof`, `initial`, `astype`, `istype`, `ispath`.

---

## 3. Procedures and arguments

### 3.1 General procedure arguments

**Shipped reference** (`/proc/arguments`, `/proc/arguments/named`):

- Parameters are declared in `()` with optional type (`mob/M`, `desc = "big
  and bad"`, `as null|num`); default value is `null` if omitted.
- **Positional** args: passing extra positional args beyond explicit params is
  permitted (available via `args` list/arglist semantics); missing args get
  default/null.
- **Named arguments**: `Proc(a=1,b=2,c=3)`, mixed positional+named, named in
  any order. Named argument not matching any parameter produces a runtime
  error; overriding procs matches names against the override's parameter names
  (preserve names to keep callers stable). Overhead slightly higher.
- `args` var holds actual argument list; `arglist()` takes an argument list and
  expands as positional args; named arguments cannot be combined incorrectly
  (`arglist() or named arguments cannot be used here` compiler errors).
- `..()` calls parent proc; `..(args...)` can reorder/forward args, including
  named args.
- `call(proc, args...)` for proc references; `call_ext()`/`load_ext()` for
  external libraries; old `call()` external-library syntax deprecated.
- Special proc settings: `set waitfor=0` (default since modern DM; callee
  sleeps detach silently), `set background=1` (run outside world tick),
  `set instant=1` (commands/verbs execute without queueing; recommended for
  high-frequency key/mouse verbs), `set hidden=1`, `set src=...`,
  `set category=...`, `set name=...`, `set desc=...`, `set popup_menu=0`,
  `set pointer=...`. `waitfor=TRUE` is obsolete/now default (compiler warnings).
- `spawn(delay)` copies local vars and scheduled block; `sleep(ticks)`,
  `flick(icon, atom)`, `animate(...)`, `missile(...)`.
- Var scopes/modifiers: `var/const`, `var/static`, `var/global`, `var/tmp`,
  `var/final`; `initial()`, `issaved`, `Write()`/`Read()` for savefiles;
  `set` statements in procs; override/final rules.
- Function/proc default return value is `null`; falling off end returns null;
  `return` value from `world/New` ignored, from `world/Topic` must be
  number/text/null (binary string `Return value from world.Topic() must be a
  number, text, or null`); `world/Tick`/`Stat` return ignored.

### 3.2 Verb argument input types

**Shipped reference** (`/verb/arguments`):

Constant input types (literal input allowed):

```text
text          // quoted text string (usually single token)
password      // un-echoed text (input() only)
message       // multi-line text
command_text  // raw remainder of command line, no tokenization
num           // number
icon          // icon file from user computer
sound         // sound file
file          // any file
key           // BYOND key name
color         // color value (rgb/name/hex)
null          // argument optional
```

Input type filters (constrain list values):

```text
mob  obj  turf  area  anything
```

- Combine with `|`, e.g. `as mob|obj in view()`, `as null|anything in
  list("on","off")`, `as null|num`, `as null|anything in contents`.
- Default value syntax `arg=default`; a default implies `null` allowed.
- Possible value list defaults to `view()` when filter includes mob/obj/turf/
  area; if no input type is specified, declared variable type determines
  mob/obj/turf/area filter.
- **Argument expanding**: list expression for an argument may reference prior
  arguments (and its own current typed text string), enabling dependent
  choices.
- `input()` supports all verb input types in dialogs; `alert()` returns button
  number; unlisted/typed validation is game responsibility.
- Builtin `client/verb/Command`? no; `set instant=1` avoids queue lag; verbs
  shown in stat/verb panels; `set hidden` hides built-ins.

---

## 4. Text literals, macros, and encoding

### 4.1 String forms

**Shipped reference** (`/DM/text`, Unicode section):

- Double-quoted strings with escapes (`\"`, `\\`, `\n`, `\t`, `\xNN`,
  `\uNNNN`, `\UNNNNNN`, `\ ` skip space, trailing backslash line continuation).
- **Document strings** `{" ... "}`: multiline, unescaped double quotes allowed,
  escapes and `[embedded]` expressions still processed; a leading/trailing
  newline is ignored.
- **Raw strings**: simple `@<delim>...<delim>` (single-line; delimiter any
  char, commonly `"`, `#`, `/`); complex `@{"..."}` or `@(DELIM)...DELIM`
  (multiline allowed, no escapes/embedded expressions; single leading/trailing
  newline ignored).
- Embedded expressions `[expr]` evaluate to text; objects use `name` with
  `\the`/`\The` article rules if no article macro; `operator""` overrides.
- `\the/\The`, `\a/\an/\A/\An`, `\he/\He`, `\she/\She`, `\his/\His`,
  `\him`, `\himself`, `\herself`, `\hers`, `\proper`, `\improper`, `\th`,
  `\s`, `\icon`, `\ref`, `\roman`, `\Roman`, `\...` (suppress final newline),
  `\t`, `\n`, `\"`, `\\`, `\<`, `\>`, `\ ` (space skip), `\` newline skip,
  `\xNN`, `\uNNNN`, `\UNNNNNN` are in the binary string table and shipped
  reference.
- `\proper`/`\improper` in object names control article/capitalization;
  undefined macros/escapes produce `undefined text macro or escape sequence:
  %.*s`, `macro \s requires preceding expression`, etc. (**Proven** strings).
- `\icon[atom]` expands to `<IMG CLASS=icon SRC=\ref[atom.icon]
  ICONSTATE='[atom.icon_state]' ...>`; query extras `ICONDIR`,
  `ICONFRAME`; `\ref[obj]` produces object reference IDs (post-512 no longer
  uses `tag` for `\ref`).
- Entities: `&amp;`, `&lt;`, `&gt;`, `&quot;`, `&copy;`, numeric decimal
  `&#N;` and hex `&#xH;`.
- UTF-8 text: `length`/`copytext`/`findtext` etc operate on **bytes**; `_char`
  variants operate on Unicode character positions; UTF-8 ranges 1–4 bytes
  (`0x00–0x7F`, `0x80–0x7FF`, `0x800–0xFFFF`, `0x10000–0x10FFFF`); invalid cuts
  produce U+FFFD replacement; old ANSI source upconverted using locale;
  `ascii2text` accepts full Unicode code points; `text2ascii` returns
  Unicode value at byte position.

### 4.2 Text output tags and CSS subset

**Shipped reference** (`/DM/text/tags`, `/DM/text/style`, `/{{appendix}}/css`):

Supported HTML tags in Dream Seeker output:

```text
<A> <ACRONYM> <B> <BIG> <BODY> <BR> <CITE> <CODE> <DFN> <DIV> <EM>
<FONT> <H1>.. <H6> <HEAD> <HTML> <I> <IMG> <KBD> <P> <PRE> <S> <SAMP>
<SMALL> <SPAN> <STRONG> <STYLE> <TITLE> <TT> <U> <VAR> <XMP>
plus non-standard <BEEP> (terminal beep)
```

- `<FONT FACE=... COLOR=... SIZE=...>` supports named/hex colors and sizes
  1..7/relative `+1`/`-1`; attributes can be unquoted if no spaces; `<A
  HREF=... TITLE=...>` hyperlinks; `<IMG>` icons (`CLASS=icon`, `SRC=...`,
  `ICONSTATE`, `ICONDIR`, `ICONFRAME`, `byondrsc`, `icon`, `icondir`,
  `iconframe`, width/height/alt/align).
- `DMTextPrinter` supports HTML/CSS style sheets (`<STYLE>` or control
  `style`), style classes/selectors, colors/backgrounds, bold/italic/
  underline/strike/blink, links visited/hover, images, margins, fonts, sizes,
  text alignment/indent, line-height, `text-shadow`, `text-overflow`,
  `-dm-text-outline` in maptext, etc.
- Supported CSS attributes matrix (Output / Maptext / Other controls):
  - `color`, `background`, `background-color` (output/maptext), `background-image` (output),
    `font`, `font-family`, `font-style`, `font-weight`, `font-size`,
    `text-decoration` (underline/overline/line-through/blink/none),
    `text-align` (justify output/maptext), `vertical-align` (maptext/other,
    top/middle/bottom), `text-indent` (output/maptext), `margin-left/right`
    (output/maptext, other), `margin-top/bottom` (other only), `margin`,
    `width`, `height`, `line-height` (output/maptext; unitless/%/em,
    <1 not respected in output), `white-space`
    (normal/nowrap/pre/pre-wrap/pre-line), `text-overflow`
    (clip/ellipsis/quoted string; maptext), `text-shadow` (maptext),
    `-dm-text-outline` (maptext: width color style with `sharp`/`square`
    keywords).
  - Pseudo-classes `:link` (output/maptext/other), `:visited` (output),
    `:active` (future/unused), `:hover` (maptext), text color changes only.
- Output/stat/grid controls have their own `style`, `link-color`,
  `visited-color`, `highlight-color`, `prefix-color`/`suffix-color`,
  `tab-*` params (doc 11).

### 4.3 Named HTML colors and `#` shorthand

**Shipped reference** (`/{{appendix}}/html-colors`):

| Name(s) | RGB |
|---|---|
| black | `#000000` |
| silver | `#C0C0C0` |
| gray/grey | `#808080` |
| white | `#FFFFFF` |
| maroon | `#800000` |
| red | `#FF0000` |
| purple | `#800080` |
| fuchsia/magenta | `#FF00FF` |
| green | `#00C000` (note BYOND green ≠ lime) |
| lime | `#00FF00` |
| olive/gold | `#808000` |
| yellow | `#FFFF00` |
| navy | `#000080` |
| blue | `#0000FF` |
| teal | `#008080` |
| aqua/cyan | `#00FFFF` |

- `#RGB` shorthand expands each nibble (`#F00` = `#FF0000`); `#RRGGBB`;
  `#RRGGBBAA` in contexts supporting alpha (maptext, atom.color, etc).
- CSS `rgba(r,g,b,a)` generated/parsed by text renderer (`rgba(%d,%d,%d,%.3f)`);
  `transparent`, `none` recognized for skin colors.

### 4.4 Color spaces

**Shipped reference** (`/{{appendix}}/color-space`) + **Proven** HLSL
implementation (doc 10 §3.3):

- `COLORSPACE_RGB = 0`: R,G,B (0..255) + optional alpha (0..255).
- `COLORSPACE_HSV = 1`: Hue 0..360 (0 red, 60 yellow, 120 green, ...),
  Saturation 0..100, Value 0..100 (brightness of largest RGB component).
- `COLORSPACE_HSL = 2`: Hue 0..360, Saturation 0..100, Luminance 0..100
  (average of min/max RGB); pure colors L=50, S=100.
- `COLORSPACE_HCY = 3`: Hue 0..360, Chroma 0..100, Y luminance 0..100
  (weighted apparent brightness, `0.299R + 0.587G + 0.114B`, matching the
  shader's `gray` vector); pure red has H=0,C=100,Y≈29.9.
- Used by `atom.color` color matrices (with `filter(type="color", space=...)`
  or animation `space`), color gradients (`"space"=COLORSPACE_*`), `rgb2num`
  optional color space argument, and HSL/HSV/HCY structs (`ColHSVA`,
  `ColHSLA`, `ColHCYA`) in binary.
- Animation color interpolation supports a `space` argument for non-matrix
  colors; filters use `FILTER_COLOR_RGB/HSV/HSL/HCY` constants (same values).

---

## 5. Object/text conversion and runtime quirks from compiler errors

**Proven** compiler/VM error strings supplementing the spec:

- `objects with lowercase names get "the" prepended` when embedded via
  `Byond_ToString`/`[obj]`; `operator""` can override.
- `Cannot read from ...`, `Cannot write to ...`, `reading from non-readable
  variable`, `writing to read-only variable`, `Cannot modify %s.%s.`,
  `Static appearances are not modifiable.` (appearance.%s), `Cannot write to
  datum.%s`, `turf out of bounds`, `bad loc`, `bad turf`, `bad mob/obj/area/
  client/datum/image/pointer/reference`.
- List runtime errors: `cannot append to list`, `wrong type of value for list`,
  `bad index`, `list index out of bounds`, `cannot read from list`,
  `illegal value`, `cannot write to indexed value in this type of list`,
  `operation not supported by this list`, `special list may not be cut/spliced`,
  `swap not allowed for this list`, `insert not allowed for this list`,
  `length of strict associative list can only be set to 0`.
- Matrix errors: `Invalid matrix`, `Failed to create matrix`, `Unknown matrix
  operation`, `Wrong number of arguments in matrix operation`, `3D rotation
  must be around a vector`, `bad angle`, `bad turn`.
- `new()` errors: `new() called with an object of type %s instead of the type
  path itself`, `Cannot create objects of type %s.`, `arglist required in new
  %s()`, `arglist not allowed in new %s()`, `Invalid location in
  new/verb(location).`, `Cannot change constant value`.
- `try/catch/throw`: `try without catch`, `catch without try`, `bad catch`,
  `throw` uncaught → `world/Error(exception)`; exceptions are `/exception`
  datums (prelude `EXCEPTION(m)`); `try` catches runtime errors; `world.Error`
  ignores return.
- `del()`/GC strings: `Del(ref type=%hu)`, `bad del`, `Finished erasure with
  refcount=%u`, infinite loop/circular refs handled by reference counting.
- `range`/`view` argument validation: `view arguments not allowed or invalid`,
  `range arguments not allowed or invalid`, `unsupported src setting`,
  `invalid view size`, `Invalid dice value`.
- `pick()` from empty list, `At least one element must have non-zero
  probability` for weighted lists, `numbers are not allowed as associative list
  keys except in alist()`, `empty prompt list`, `bad output value`, `bad input
  src`, `bad sound/url/resource file`.
- Runtime recursion/infinite loop messages: `Maximum recursion level reached
  (perhaps there is an infinite loop). To avoid this safety check, set
  world.loop_checks=0.`, `Infinite loop suspected--switching proc to
  background. If it is not an infinite loop, either do 'set background=1' or
  set world.loop_checks=0.`, `Maximum recursion reached`.

---

## 6. Evidence and gaps

- **Proven**: numeric model statements from shipped reference verified against
  4-byte float CByondValue; full operator/built-in names/compiler error strings;
  text macro/tag/CSS/color tables from shipped reference cross-checked with
  binary `DMTextPrinter`/strings; color-space constants and shader conversions
  in doc 10; prelude macros for `operator""`/matrix/vector.
- **Shipped reference**: exact operator fallback rules, argument semantics,
  verb input types, CSS support matrix, named color values, color-space
  definitions.
- **Unknown**: any undocumented compiler optimizations beyond the noted
  `**`/`operator*` shortcuts; any historical operator-name aliases beyond the
  prelude-verified `operator-=` (the reference table's `operator--(B)` is a
  documentation typo).
