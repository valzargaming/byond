# Appendix: DM standard constants (BYOND 516.1692)

Extracted verbatim from the embedded compiler prelude in `byondcore.dll`
(version 516.1692). The full text is in
[`dm-standard-prelude.txt`](dm-standard-prelude.txt). Every constant below is
also emitted as a `#define` macro by the compiler; many also have legacy
`var/const` copies in the prelude.

## Directions

| Macro | Value |
|---|---:|
| `NORTH` | 1 |
| `SOUTH` | 2 |
| `EAST` | 4 |
| `WEST` | 8 |
| `NORTHEAST` | 5 |
| `NORTHWEST` | 9 |
| `SOUTHEAST` | 6 |
| `SOUTHWEST` | 10 |
| `UP` | 16 |
| `DOWN` | 32 |

## Eye, sight, perspective

| Macro | Value |
|---|---:|
| `BLIND` | 1 |
| `SEEINVIS` (legacy macro) | 2 |
| `SEEMOBS` / `SEEOBJS` / `SEETURFS` (legacy no-underscore macros) | 4 / 8 / 16 |
| `SEE_MOBS` | 4 |
| `SEE_OBJS` | 8 |
| `SEE_TURFS` | 16 |
| `SEE_SELF` | 32 |
| `SEE_INFRA` | 64 |
| `SEE_PIXELS` | 256 |
| `SEE_THRU` | 512 |
| `SEE_BLACKNESS` | 1024 |
| `MOB_PERSPECTIVE` | 0 |
| `EYE_PERSPECTIVE` | 1 |
| `EDGE_PERSPECTIVE` | 2 |

## Movement modes

| Macro | Value |
|---|---:|
| `LEGACY_MOVEMENT_MODE` | 0 |
| `TILE_MOVEMENT_MODE` | 1 |
| `PIXEL_MOVEMENT_MODE` | 2 |

## Layers and planes

| Macro | Value |
|---|---:|
| `FLOAT_LAYER` | -1 |
| `AREA_LAYER` | 1 |
| `TURF_LAYER` | 2 |
| `OBJ_LAYER` | 3 |
| `MOB_LAYER` | 4 |
| `FLY_LAYER` | 5 |
| `EFFECTS_LAYER` | 5000 |
| `TOPDOWN_LAYER` | 10000 |
| `BACKGROUND_LAYER` | 20000 |
| `FLOAT_PLANE` | -32767 |

## Map formats

| Macro | Value |
|---|---:|
| `TOPDOWN_MAP` | 0 |
| `ISOMETRIC_MAP` | 1 |
| `SIDE_MAP` | 2 |
| `TILED_ICON_MAP` | 32768 |

## Gliding / `animate_movement`

| Macro | Value |
|---|---:|
| `NO_STEPS` | 0 |
| `FORWARD_STEPS` | 1 |
| `SLIDE_STEPS` | 2 |
| `SYNC_STEPS` | 3 |

## `appearance_flags`

| Macro | Value |
|---|---:|
| `LONG_GLIDE` | 1 |
| `RESET_COLOR` | 2 |
| `RESET_ALPHA` | 4 |
| `RESET_TRANSFORM` | 8 |
| `NO_CLIENT_COLOR` | 16 |
| `KEEP_TOGETHER` | 32 |
| `KEEP_APART` | 64 |
| `PLANE_MASTER` | 128 |
| `TILE_BOUND` | 256 |
| `PIXEL_SCALE` | 512 |
| `PASS_MOUSE` | 1024 |
| `TILE_MOVER` | 2048 |

## Truth values and genders

| Macro | Value |
|---|---|
| `TRUE` | 1 |
| `FALSE` | 0 |
| `MALE` | `"male"` |
| `FEMALE` | `"female"` |
| `NEUTER` | `"neuter"` |
| `PLURAL` | `"plural"` |

## Mouse pointers and buttons

| Macro | Value |
|---|---:|
| `MOUSE_INACTIVE_POINTER` | 0 |
| `MOUSE_ACTIVE_POINTER` | 1 |
| `MOUSE_DRAG_POINTER` | 3 |
| `MOUSE_DROP_POINTER` | 4 |
| `MOUSE_ARROW_POINTER` | 5 |
| `MOUSE_CROSSHAIRS_POINTER` | 6 |
| `MOUSE_HAND_POINTER` | 7 |
| `MOUSE_LEFT_BUTTON` | 1 |
| `MOUSE_RIGHT_BUTTON` | 2 |
| `MOUSE_MIDDLE_BUTTON` | 4 |
| `MOUSE_CTRL_KEY` | 8 |
| `MOUSE_SHIFT_KEY` | 16 |
| `MOUSE_ALT_KEY` | 32 |
| `MOUSE_LINK` | 64 |
| `MOUSE_X1_BUTTON` | 128 |
| `MOUSE_X2_BUTTON` | 256 |

(Value 2 is not assigned to any pointer constant in the prelude.)

## Control freak flags

| Macro | Value |
|---|---:|
| `CONTROL_FREAK_ALL` | 1 |
| `CONTROL_FREAK_SKIN` | 2 |
| `CONTROL_FREAK_MACROS` | 4 |

## Platform names

| Macro | Value |
|---|---|
| `MS_WINDOWS` | `"MS Windows"` |
| `UNIX` | `"UNIX"` |

## Runtime interface type bits (`_dm_interface`)

| Macro | Value |
|---|---:|
| `_DM_datum` | 0x001 |
| `_DM_atom` | 0x002 |
| `_DM_movable` | 0x004 |
| `_DM_sound` | 0x020 |
| `_DM_image` | 0x040 |
| `_DM_Icon` | 0x100 |
| `_DM_RscFile` | 0x200 |
| `_DM_Matrix` | 0x400 |
| `_DM_Database` | 0x1000 |
| `_DM_Regex` | 0x2000 |
| `_DM_Special` | 0x4000 |
| `_DM_Wrapper` | 0x8000 |

## Sound flags

| Macro | Value |
|---|---:|
| `SOUND_MUTE` | 1 |
| `SOUND_PAUSED` | 2 |
| `SOUND_STREAM` | 4 |
| `SOUND_UPDATE` | 16 |

## Icon blend operations

| Macro | Value |
|---|---:|
| `ICON_ADD` | 0 |
| `ICON_SUBTRACT` | 1 |
| `ICON_MULTIPLY` | 2 |
| `ICON_OVERLAY` | 3 |
| `ICON_AND` | 4 |
| `ICON_OR` | 5 |
| `ICON_UNDERLAY` | 6 |

## Matrix operations

| Macro | Value |
|---|---:|
| `MATRIX_COPY` | 0 |
| `MATRIX_MULTIPLY` | 1 |
| `MATRIX_ADD` | 2 |
| `MATRIX_SUBTRACT` | 3 |
| `MATRIX_INVERT` | 4 |
| `MATRIX_ROTATE` | 5 |
| `MATRIX_SCALE` | 6 |
| `MATRIX_TRANSLATE` | 7 |
| `MATRIX_INTERPOLATE` | 8 |
| `MATRIX_MODIFY` | 128 |

## Animation easing and flags

| Macro | Value |
|---|---:|
| `LINEAR_EASING` | 0 |
| `SINE_EASING` | 1 |
| `CIRCULAR_EASING` | 2 |
| `CUBIC_EASING` | 3 |
| `BOUNCE_EASING` | 4 |
| `ELASTIC_EASING` | 5 |
| `BACK_EASING` | 6 |
| `QUAD_EASING` | 7 |
| `JUMP_EASING` | 8 |
| `EASE_IN` | 64 |
| `EASE_OUT` | 128 |
| `ANIMATION_END_NOW` | 1 |
| `ANIMATION_LINEAR_TRANSFORM` | 2 |
| `ANIMATION_PARALLEL` | 4 |
| `ANIMATION_SLICE` | 8 |
| `ANIMATION_END_LOOP` | 16 |
| `ANIMATION_RELATIVE` | 256 |
| `ANIMATION_CONTINUE` | 512 |

## Blend modes

| Macro | Value |
|---|---:|
| `BLEND_DEFAULT` | 0 |
| `BLEND_OVERLAY` | 1 |
| `BLEND_ADD` | 2 |
| `BLEND_SUBTRACT` | 3 |
| `BLEND_MULTIPLY` | 4 |
| `BLEND_INSET_OVERLAY` | 5 |

## `vis_flags`

| Macro | Value |
|---|---:|
| `VIS_INHERIT_ICON` | 1 |
| `VIS_INHERIT_ICON_STATE` | 2 |
| `VIS_INHERIT_DIR` | 4 |
| `VIS_INHERIT_LAYER` | 8 |
| `VIS_INHERIT_PLANE` | 16 |
| `VIS_INHERIT_ID` | 32 |
| `VIS_UNDERLAY` | 64 |
| `VIS_HIDE` | 128 |

## Database operations

| Macro | Value |
|---|---:|
| `DATABASE_OPEN` | 0 |
| `DATABASE_CLOSE` | 1 |
| `DATABASE_ERROR_CODE` | 2 |
| `DATABASE_ERROR` | 3 |
| `DATABASE_QUERY_CLEAR` | 4 |
| `DATABASE_QUERY_ADD` | 5 |
| `DATABASE_QUERY_EXEC` | 8 |
| `DATABASE_QUERY_NEXT` | 9 |
| `DATABASE_QUERY_ABORT` | 10 |
| `DATABASE_QUERY_RESET` | 11 |
| `DATABASE_QUERY_ROWS_AFFECTED` | 12 |
| `DATABASE_ROW_COLUMN_NAMES` | 16 |
| `DATABASE_ROW_COLUMN_VALUE` | 17 |
| `DATABASE_ROW_LIST` | 18 |

## Filter flags and color spaces

| Macro | Value |
|---|---:|
| `WAVE_SIDEWAYS` | 1 |
| `WAVE_BOUNDED` | 2 |
| `MASK_INVERSE` | 1 |
| `MASK_SWAP` | 2 |
| `OUTLINE_SHARP` | 1 |
| `OUTLINE_SQUARE` | 2 |
| `FILTER_OVERLAY` | 1 |
| `FILTER_UNDERLAY` | 2 |
| `FILTER_COLOR_RGB` | 0 |
| `FILTER_COLOR_HSV` | 1 |
| `FILTER_COLOR_HSL` | 2 |
| `FILTER_COLOR_HCY` | 3 |
| `COLORSPACE_RGB` | 0 |
| `COLORSPACE_HSV` | 1 |
| `COLORSPACE_HSL` | 2 |
| `COLORSPACE_HCY` | 3 |

## `world.Profile` flags

| Macro | Value |
|---|---:|
| `PROFILE_STOP` | 1 |
| `PROFILE_CLEAR` | 2 |
| `PROFILE_AVERAGE` | 4 |
| `PROFILE_START` | 0 |
| `PROFILE_REFRESH` | 0 |
| `PROFILE_RESTART` | 2 |

## Generator RNG modes

| Macro | Value |
|---|---:|
| `UNIFORM_RAND` | 0 |
| `NORMAL_RAND` | 1 |
| `LINEAR_RAND` | 2 |
| `SQUARE_RAND` | 3 |

## JSON flags

| Macro | Value |
|---|---:|
| `JSON_PRETTY_PRINT` | 1 |
| `JSON_ENCODE_STRICT` | 2 |
| `JSON_STRICT` | 1 |
| `JSON_ALLOW_COMMENTS` | 2 |

## Other prelude macros

| Macro | Value / definition |
|---|---|
| `ASSERT(c)` | `if(!(c)) {CRASH("[__FILE__]:[__LINE__]:Assertion Failed: [#c]"); }` |
| `EXCEPTION(m)` | `new/exception((m),__FILE__,__LINE__)` |
| `REGEX_QUOTE(a)` | `regex((a), 1)` |
| `REGEX_QUOTE_REPLACEMENT(a)` | `regex((a), 2)` |
