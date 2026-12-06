import * as React from "react"
import { Eye, EyeOff } from "lucide-react"
import { useTranslation } from "react-i18next"

import { cn } from "@/lib/utils"

export interface InputProps
  extends React.InputHTMLAttributes<HTMLInputElement> {
  error?: string;
}

const inputClasses =
  "flex h-10 w-full rounded-lg border border-input bg-white px-3 py-2 text-sm shadow-[0_1px_2px_rgba(15,23,42,0.03)] ring-offset-background transition-[border-color,box-shadow] file:border-0 file:bg-transparent file:text-sm file:font-medium file:text-foreground placeholder:text-muted-foreground focus-visible:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/10 disabled:cursor-not-allowed disabled:bg-muted/60 disabled:opacity-60 dark:bg-slate-950"

const Input = React.forwardRef<HTMLInputElement, InputProps>(
  ({ className, type, error, ...props }, ref) => {
    // Every password field gets a show / hide button
    if (type === "password") {
      return <PasswordInput className={className} error={error} ref={ref} {...props} />
    }

    return (
      <input
        type={type}
        className={cn(inputClasses, error && "border-destructive", className)}
        ref={ref}
        {...props}
      />
    )
  }
)
Input.displayName = "Input"

const PasswordInput = React.forwardRef<HTMLInputElement, Omit<InputProps, "type">>(
  ({ className, error, ...props }, ref) => {
    const { t } = useTranslation()
    const [visible, setVisible] = React.useState(false)
    const [hasOwnToggle, setHasOwnToggle] = React.useState(false)
    const wrapRef = React.useRef<HTMLDivElement>(null)

    // Fields that already draw their own absolutely positioned toggle button next to the input
    // keep it, so two eye buttons never show on one field.
    React.useLayoutEffect(() => {
      const parent = wrapRef.current?.parentElement
      const found = !!parent && Array.from(parent.children).some(
        (child) =>
          child !== wrapRef.current &&
          child.tagName === "BUTTON" &&
          getComputedStyle(child).position === "absolute"
      )
      setHasOwnToggle((current) => (current === found ? current : found))
    })

    const showToggle = !hasOwnToggle && !props.disabled
    const Icon = visible ? EyeOff : Eye

    return (
      <div ref={wrapRef} className="relative w-full">
        <input
          type={visible && !hasOwnToggle ? "text" : "password"}
          className={cn(inputClasses, error && "border-destructive", showToggle && "pe-11", className)}
          ref={ref}
          {...props}
        />
        {showToggle && (
          <button
            type="button"
            tabIndex={-1}
            onClick={() => setVisible((v) => !v)}
            aria-label={visible ? t("Hide password") : t("Show password")}
            aria-pressed={visible}
            className="absolute end-1.5 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground transition hover:bg-primary/10 hover:text-primary"
          >
            <Icon className="h-4 w-4" />
          </button>
        )}
      </div>
    )
  }
)
PasswordInput.displayName = "PasswordInput"

export { Input }
