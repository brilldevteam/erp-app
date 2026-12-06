import * as React from "react"
import * as SwitchPrimitives from "@radix-ui/react-switch"

const Switch = React.forwardRef<
  React.ElementRef<typeof SwitchPrimitives.Root>,
  React.ComponentPropsWithoutRef<typeof SwitchPrimitives.Root>
>(({ className, ...props }, ref) => {
  const isRTL = typeof window !== 'undefined' && document.documentElement.dir === 'rtl';
  
  return (
    <SwitchPrimitives.Root
      className={`peer inline-flex flex-row h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:bg-primary data-[state=unchecked]:bg-input dark:data-[state=unchecked]:bg-slate-600 dark:data-[state=unchecked]:border-slate-500 dark:enabled:hover:data-[state=unchecked]:bg-slate-500 ${className}`}
      {...props}
      ref={ref}
    >
      <SwitchPrimitives.Thumb 
        className={`pointer-events-none block h-5 w-5 rounded-full bg-background dark:bg-slate-100 shadow-lg ring-0 transition-transform data-[state=unchecked]:translate-x-0 ${isRTL ? 'data-[state=checked]:-translate-x-5' : 'data-[state=checked]:translate-x-5'}`} 
      />
    </SwitchPrimitives.Root>
  )
})
Switch.displayName = SwitchPrimitives.Root.displayName

export { Switch }