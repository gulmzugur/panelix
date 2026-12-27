const panelix = {
  "blue": "#1642BF",
  "indigo": "#4145E8",
  "azure": "#429BFF",
  "midnight": "#091432",
  "slate": "#394966",
  "ice": "#ECF3FF",
  "mist": "#DCE6F5",
  "white": "#FFFFFF",
  "success": "#22C55E",
  "warning": "#F59E0B",
  "danger": "#EF4444",
  "info": "#3B82F6"
};

// Semantic colors follow the active theme and support utilities such as bg-brand/25.
function token(name) {
  const color = `var(--${name})`;
  return ({ opacityValue }) => opacityValue === undefined
    ? color
    : `color-mix(in srgb, ${color} calc(${opacityValue} * 100%), transparent)`;
}

tailwind.config = {
  plugins: [
    ({ addBase, theme }) => {
      addBase({
        ":root": {
          "--panelix-gradient": "linear-gradient(45deg, var(--panelix-indigo) 0%, var(--panelix-blue) 50%, var(--panelix-azure) 100%)",
          "--px-navy": "var(--panelix-midnight)",
          "--px-navy-dark": "var(--panelix-midnight)",
          "--px-success": "var(--panelix-success)",
          "--px-warning": "var(--panelix-warning)",
          "--px-danger": "var(--panelix-danger)",
          "--px-info": "var(--panelix-info)",
          "--px-primary-hover": "var(--panelix-indigo)",
          "--px-canvas": "var(--panelix-white)",
          "--px-surface": "var(--panelix-white)",
          "--px-surface-soft": "var(--panelix-ice)",
          "--px-border": "var(--panelix-mist)",
          "--px-text": "var(--panelix-midnight)",
          "--px-muted": "var(--panelix-slate)",
          "--px-primary": "var(--panelix-blue)",
          "--px-violet": "var(--panelix-indigo)"
        },
        ".dark": {
          "color-scheme": "dark",
          "--px-canvas": "var(--panelix-midnight)",
          "--px-surface": "color-mix(in srgb,var(--panelix-midnight) 86%,var(--panelix-slate))",
          "--px-surface-soft": "color-mix(in srgb,var(--panelix-midnight) 72%,var(--panelix-slate))",
          "--px-border": "color-mix(in srgb,var(--panelix-midnight) 40%,var(--panelix-slate))",
          "--px-text": "var(--panelix-white)",
          "--px-muted": "var(--panelix-mist)",
          "--px-primary": "color-mix(in srgb,var(--panelix-azure) 62%,var(--panelix-white))",
          "--px-violet": "var(--px-primary)"
        },
        ":root,.dark": {
          "--px-surface-hover": "var(--px-surface-soft)",
          "--px-primary-soft": "var(--px-surface-soft)",
          "--px-text-strong": "var(--px-text)",
          "--px-text-2": "var(--px-text)",
          "--px-muted-2": "var(--px-muted)",
          "--px-border-soft": "var(--px-border)",
          "--px-border-strong": "var(--px-border)",
          "--px-success-soft": "color-mix(in srgb,var(--px-success) 12%,var(--px-surface))",
          "--px-warning-soft": "color-mix(in srgb,var(--px-warning) 12%,var(--px-surface))",
          "--px-danger-soft": "color-mix(in srgb,var(--px-danger) 10%,var(--px-surface))",
          "--px-danger-ink": "color-mix(in srgb,var(--px-danger) 52%,var(--px-text))"
        },
        "[hidden], [x-cloak], dialog:not([open])": {
          "display": "none !important"
        }
      });
      const palette = theme('colors.panelix');
      addBase({ ':root': Object.fromEntries(
        Object.entries(palette).map(([key, value]) => [`--panelix-${key}`, value])
      ) });
    }
  ],
  darkMode: 'class',
  theme: {
    extend: {
      animation: { drawer: 'drawer .2s ease-out' },
      keyframes: {
        "drawer": {
          "from": {
            "transform": "translateX(100%)"
          },
          "to": {
            "transform": "translateX(0)"
          }
        },
        "pxPulse": {
          "0%,100%": {
            "opacity": "1"
          },
          "50%": {
            "opacity": ".45"
          }
        },
        "pxPageIn": {
          "from": {
            "opacity": "0",
            "transform": "translateY(4px)"
          },
          "to": {
            "opacity": "1",
            "transform": "none"
          }
        },
        "pxModalIn": {
          "from": {
            "opacity": "0",
            "transform": "translateY(10px) scale(.97)"
          },
          "to": {
            "opacity": "1",
            "transform": "none"
          }
        },
        "pxCaret": {
          "50%": {
            "opacity": "0"
          }
        },
        "pxPopIn": {
          "from": {
            "opacity": "0",
            "transform": "translateY(-4px)"
          },
          "to": {
            "opacity": "1",
            "transform": "none"
          }
        },
        "pxFlow": {
          "to": {
            "stroke-dashoffset": "-24"
          }
        },
        "pxShimmer": {
          "to": {
            "transform": "translateX(100%)"
          }
        },
        "pxSpin": {
          "to": {
            "transform": "rotate(360deg)"
          }
        },
        "pxDots": {
          "0%, 80%, 100%": {
            "opacity": ".25",
            "transform": "scale(.8)"
          },
          "40%": {
            "opacity": "1",
            "transform": "scale(1)"
          }
        },
        "pxIndet": {
          "from": {
            "left": "-36%"
          },
          "to": {
            "left": "100%"
          }
        },
        "pxBulkIn": {
          "from": {
            "opacity": "0",
            "transform": "translateY(-6px)"
          },
          "to": {
            "opacity": "1",
            "transform": "none"
          }
        },
        "opaque": {
          "0%": {
            "opacity": "0"
          },
          "to": {
            "opacity": "1"
          }
        },
        "resizeanim": {
          "0%,\n  to": {
            "opacity": "0"
          }
        }
      },
      fontFamily: {
        sans: ['Geist', 'ui-sans-serif', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif'],
        mono: ['"Geist Mono"', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', 'monospace'],
      },
      colors: {
        panelix,
        canvas: token('px-canvas'),
        surface: token('px-surface'),
        'surface-soft': token('px-surface-soft'),
        'surface-hover': token('px-surface-hover'),
        line: token('px-border'),
        'line-soft': token('px-border-soft'),
        'line-strong': token('px-border-strong'),
        ink: token('px-text'),
        'ink-strong': token('px-text-strong'),
        'ink-2': token('px-text-2'),
        muted: token('px-muted'),
        'muted-2': token('px-muted-2'),
        brand: token('px-primary'),
        'brand-hover': token('px-primary-hover'),
        'brand-soft': token('px-primary-soft'),
        navy: token('px-navy'),
        'navy-dark': token('px-navy-dark'),
        ok: token('px-success'),
        'ok-soft': token('px-success-soft'),
        warn: token('px-warning'),
        'warn-soft': token('px-warning-soft'),
        bad: token('px-danger'),
        'bad-soft': token('px-danger-soft'),
        vio: token('px-violet'),
        info: token('px-info'),
        page: token('panelix-white'), dpage: token('panelix-midnight'), card: token('panelix-white'), dcard: token('panelix-midnight'),
        mut: token('panelix-slate'), dmut: token('panelix-mist'), soft: token('panelix-ice'), dsoft: token('panelix-midnight'),
        accent: token('panelix-ice'), daccent: token('panelix-midnight'), dline: token('panelix-midnight'), dink: token('panelix-ice'),
      },
      boxShadow: {
        panel: '0 1px 2px color-mix(in srgb,var(--panelix-midnight) 2.5%,transparent)',
        dropdown: '0 8px 24px color-mix(in srgb,var(--panelix-midnight) 10%,transparent)',
        drawer: '0 24px 64px color-mix(in srgb,var(--panelix-midnight) 16%,transparent)',
      },
    },
  },
};
