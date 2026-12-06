const plugin = require("tailwindcss/plugin");

/*
 * Shared entrance motion, used by the base UI components so every package gets it:
 *   animate-fade-up  one element fades in and rises a few px; siblings that use it
 *                    (cards in a grid) start one after another
 *   animate-stagger  on a parent: its children do the same in sequence (table rows, lists)
 * Delays are capped so long lists never wait, and everything is off for reduced motion.
 */
const STEP_MS = 45;
const MAX_STEPS = 10;
const staggerDelays = (selector) =>
  Object.fromEntries(
    Array.from({ length: MAX_STEPS - 1 }, (_, i) => [
      `${selector}:nth-child(${i + 2})`,
      { animationDelay: `${(i + 1) * STEP_MS}ms` },
    ]).concat([[`${selector}:nth-child(n+${MAX_STEPS + 1})`, { animationDelay: `${MAX_STEPS * STEP_MS}ms` }]])
  );

const motion = plugin(({ addBase, addUtilities }) => {
  addBase({
    "@keyframes fade-up": {
      from: { opacity: "0", transform: "translateY(6px)" },
      to: { opacity: "1", transform: "none" },
    },
  });
  const enter = { animation: "fade-up 0.45s cubic-bezier(0.22, 1, 0.36, 1) backwards" };
  addUtilities({
    ".animate-fade-up": enter,
    ...staggerDelays(".animate-fade-up"),
    ".animate-stagger > *": enter,
    ...staggerDelays(".animate-stagger > *"),
    "@media (prefers-reduced-motion: reduce)": {
      ".animate-fade-up, .animate-stagger > *": { animation: "none" },
    },
  });
});

/** @type {import('tailwindcss').Config} */
module.exports = {
  darkMode: ["class"],
  content: [
      "./resources/views/**/*.blade.php",
      "./resources/js/**/*.tsx",
      "./packages/workdo/*/src/Resources/js/**/*.tsx",
  ],
  prefix: "",
  theme: {
  	container: {
  		center: 'true',
  		padding: '2rem',
  		screens: {
  			'2xl': '1400px'
  		}
  	},
  	extend: {
		fontFamily: {
			sans: ['"Instrument Sans"', 'ui-sans-serif', 'system-ui', '-apple-system', '"Segoe UI"', 'sans-serif'],
			display: ['Archivo', '"Instrument Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
			mono: ['"JetBrains Mono"', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', 'monospace']
		},
  		colors: {
  			border: 'hsl(var(--border))',
  			input: 'hsl(var(--input))',
  			ring: 'hsl(var(--ring))',
  			background: 'hsl(var(--background))',
  			foreground: 'hsl(var(--foreground))',
  			primary: {
  				DEFAULT: 'hsl(var(--primary))',
  				foreground: 'hsl(var(--primary-foreground))'
  			},
  			secondary: {
  				DEFAULT: 'hsl(var(--secondary))',
  				foreground: 'hsl(var(--secondary-foreground))'
  			},
  			destructive: {
  				DEFAULT: 'hsl(var(--destructive))',
  				foreground: 'hsl(var(--destructive-foreground))'
  			},
  			muted: {
  				DEFAULT: 'hsl(var(--muted))',
  				foreground: 'hsl(var(--muted-foreground))'
  			},
  			accent: {
  				DEFAULT: 'hsl(var(--accent))',
  				foreground: 'hsl(var(--accent-foreground))'
  			},
  			popover: {
  				DEFAULT: 'hsl(var(--popover))',
  				foreground: 'hsl(var(--popover-foreground))'
  			},
  			card: {
  				DEFAULT: 'hsl(var(--card))',
  				foreground: 'hsl(var(--card-foreground))'
  			},
  			sidebar: {
  				DEFAULT: 'hsl(var(--sidebar-background))',
  				foreground: 'hsl(var(--sidebar-foreground))',
  				primary: 'hsl(var(--sidebar-primary))',
  				'primary-foreground': 'hsl(var(--sidebar-primary-foreground))',
  				accent: 'hsl(var(--sidebar-accent))',
  				'accent-foreground': 'hsl(var(--sidebar-accent-foreground))',
  				border: 'hsl(var(--sidebar-border))',
  				ring: 'hsl(var(--sidebar-ring))'
  			}
  		},
  		borderRadius: {
  			lg: 'var(--radius)',
  			md: 'calc(var(--radius) - 2px)',
  			sm: 'calc(var(--radius) - 4px)'
  		},
  		keyframes: {
  			'accordion-down': {
  				from: {
  					height: '0'
  				},
  				to: {
  					height: 'var(--radix-accordion-content-height)'
  				}
  			},
  			'accordion-up': {
  				from: {
  					height: 'var(--radix-accordion-content-height)'
  				},
  				to: {
  					height: '0'
  				}
  			},
  			// Dialogs grow out of the clicked point (--dialog-from-x/y, set in ui/dialog.tsx),
  			// overshoot slightly, then settle; closing shrinks back to that point
  			'dialog-pop-in': {
  				'0%': {
  					opacity: '0',
  					transform: 'translate(calc(-50% + var(--dialog-from-x, 0px)), calc(-50% + var(--dialog-from-y, 0px))) scale(0.15)'
  				},
  				'55%': {
  					opacity: '1'
  				},
  				'70%': {
  					transform: 'translate(-50%, -50%) scale(1.015)'
  				},
  				'100%': {
  					opacity: '1',
  					transform: 'translate(-50%, -50%) scale(1)'
  				}
  			},
  			'dialog-pop-out': {
  				'0%': {
  					opacity: '1',
  					transform: 'translate(-50%, -50%) scale(1)'
  				},
  				'100%': {
  					opacity: '0',
  					transform: 'translate(calc(-50% + var(--dialog-from-x, 0px)), calc(-50% + var(--dialog-from-y, 0px))) scale(0.15)'
  				}
  			},
  			// Opacity only: a translate would flash the dialog's scrollbar
  			// Radix Collapsible (sidebar sections and the like) slides open / closed
  			'collapsible-down': {
  				from: {
  					height: '0',
  					opacity: '0'
  				},
  				to: {
  					height: 'var(--radix-collapsible-content-height)',
  					opacity: '1'
  				}
  			},
  			'collapsible-up': {
  				from: {
  					height: 'var(--radix-collapsible-content-height)',
  					opacity: '1'
  				},
  				to: {
  					height: '0',
  					opacity: '0'
  				}
  			},
  			'dialog-content-rise': {
  				from: {
  					opacity: '0'
  				},
  				to: {
  					opacity: '1'
  				}
  			}
  		},
  		animation: {
  			'accordion-down': 'accordion-down 0.2s ease-out',
  			'accordion-up': 'accordion-up 0.2s ease-out',
  			// "backwards" only: once it ends the element's own translate classes apply again
  			'collapsible-down': 'collapsible-down 0.22s ease-out',
  			'collapsible-up': 'collapsible-up 0.18s ease-in',
  			'dialog-pop-in': 'dialog-pop-in 450ms cubic-bezier(0.22, 1, 0.36, 1) backwards',
  			'dialog-pop-out': 'dialog-pop-out 220ms cubic-bezier(0.4, 0, 1, 1) forwards',
  			'dialog-content-rise': 'dialog-content-rise 350ms cubic-bezier(0.22, 1, 0.36, 1) backwards'
  		}
  	}
  },
  plugins: [require("tailwindcss-animate"), motion],
}
