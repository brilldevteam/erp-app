"use client"

import * as React from "react"
import * as SelectPrimitive from "@radix-ui/react-select"
import { Check, ChevronDown, ChevronUp, Search } from "lucide-react"
import { Input } from "./input"

import { cn } from "@/lib/utils"

const Select = SelectPrimitive.Root

const SelectGroup = SelectPrimitive.Group

const SelectValue = SelectPrimitive.Value

const SelectTrigger = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.Trigger>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.Trigger>
>(({ className, children, ...props }, ref) => (
  <SelectPrimitive.Trigger
    ref={ref}
    className={cn(
      "!flex h-10 w-full items-center justify-between rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background data-[placeholder]:text-muted-foreground focus:outline-none focus:border-primary disabled:cursor-not-allowed disabled:opacity-50 [&>span]:line-clamp-1",
      className
    )}
    {...props}
  >
    {children}
    <SelectPrimitive.Icon asChild>
      <ChevronDown className="h-4 w-4 opacity-50 ml-2 rtl:ml-0 rtl:mr-2" />
    </SelectPrimitive.Icon>
  </SelectPrimitive.Trigger>
))
SelectTrigger.displayName = SelectPrimitive.Trigger.displayName

const SelectScrollUpButton = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.ScrollUpButton>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.ScrollUpButton>
>(({ className, ...props }, ref) => (
  <SelectPrimitive.ScrollUpButton
    ref={ref}
    className={cn(
      "flex cursor-default items-center justify-center py-1",
      className
    )}
    {...props}
  >
    <ChevronUp className="h-4 w-4" />
  </SelectPrimitive.ScrollUpButton>
))
SelectScrollUpButton.displayName = SelectPrimitive.ScrollUpButton.displayName

const SelectScrollDownButton = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.ScrollDownButton>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.ScrollDownButton>
>(({ className, ...props }, ref) => (
  <SelectPrimitive.ScrollDownButton
    ref={ref}
    className={cn(
      "flex cursor-default items-center justify-center py-1",
      className
    )}
    {...props}
  >
    <ChevronDown className="h-4 w-4" />
  </SelectPrimitive.ScrollDownButton>
))
SelectScrollDownButton.displayName =
  SelectPrimitive.ScrollDownButton.displayName

const SelectContent = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.Content> & {
    searchable?: boolean
  }
>(({ className, children, position = "popper", searchable = false, ...props }, ref) => {
  const [search, setSearch] = React.useState("")
  const searchInputCleanupRef = React.useRef<(() => void) | null>(null)

  // Radix's Select.Content keeps our whole subtree (including this search
  // input) around continuously: while closed it's portalled into an off-DOM
  // DocumentFragment, and each time the popover opens Radix mounts a brand
  // new internal Content implementation (a genuinely fresh `<input>` DOM
  // node every time) rather than reusing the previous one. A `useEffect`
  // declared on this outer wrapper only runs once for the wrapper's own
  // (single, never remounted) lifetime, so it can't react to those later
  // remounts — the fix has to be a callback ref, which React invokes on
  // every single one of those real mounts.
  //
  // Two problems this solves, both caused by Radix's own Content behavior:
  // 1) Radix focuses the selected/first item itself once the popover is
  //    positioned, overriding our `autoFocus` — so focus needs reclaiming,
  //    repeatedly, since Radix reasserts it more than once while open.
  // 2) Radix's Content also runs its own keydown handler (typeahead +
  //    arrow/home/end nav) that would steal focus back to a matching item
  //    while typing; a real native listener guarantees the event never
  //    bubbles up to it (React's synthetic stopPropagation is not reliable
  //    here since both handlers share the same synthetic dispatch).
  const searchInputRef = React.useCallback((node: HTMLInputElement | null) => {
    searchInputCleanupRef.current?.()
    searchInputCleanupRef.current = null
    if (!node) return

    setSearch("")

    const stopNativePropagation = (event: Event) => event.stopPropagation()
    node.addEventListener("keydown", stopNativePropagation)
    node.addEventListener("keyup", stopNativePropagation)
    node.addEventListener("keypress", stopNativePropagation)

    // Keep reclaiming for as long as this exact input stays mounted. This
    // naturally stops the moment the dropdown closes and the input
    // unmounts, via the cleanup below cancelling the frame.
    let frame = requestAnimationFrame(function reclaimFocus() {
      if (document.activeElement !== node) node.focus()
      frame = requestAnimationFrame(reclaimFocus)
    })

    searchInputCleanupRef.current = () => {
      cancelAnimationFrame(frame)
      node.removeEventListener("keydown", stopNativePropagation)
      node.removeEventListener("keyup", stopNativePropagation)
      node.removeEventListener("keypress", stopNativePropagation)
    }
  }, [])

  // Note: items are hidden via style/disabled rather than removed from the
  // tree. Radix Select tracks a collection of mounted items for keyboard
  // navigation and focus management; unmounting items on every keystroke
  // causes it to re-run that focus logic and steal focus from the search
  // input after the first character.
  const filteredChildren = React.useMemo(() => {
    if (!searchable || !search) return children

    const extractText = (node: any): string => {
      if (!node) return ''
      if (typeof node === 'string' || typeof node === 'number') return String(node)
      if (Array.isArray(node)) return node.map(extractText).join(' ')
      if (React.isValidElement(node) && (node.props as any)) return extractText((node.props as any).children)
      return ''
    }

    return React.Children.map(children, (child) => {
      if (!React.isValidElement(child) || !child.props.children) return child
      if (child.props["data-search-persistent"]) return child

      const text = extractText(child.props.children)
      const matches = text.toLowerCase().includes(search.toLowerCase())

      if (matches) return child

      return React.cloneElement(child, {
        style: { ...(child.props.style || {}), display: "none" },
        "aria-hidden": true,
        disabled: true,
      })
    })
  }, [children, search, searchable])

  return (
    <SelectPrimitive.Portal>
      <SelectPrimitive.Content
        ref={ref}
        className={cn(
          "relative z-50 max-h-[--radix-select-content-available-height] min-w-[8rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 origin-[--radix-select-content-transform-origin]",
          position === "popper" &&
            "data-[side=bottom]:translate-y-1 data-[side=left]:-translate-x-1 data-[side=right]:translate-x-1 data-[side=top]:-translate-y-1 max-w-[var(--radix-select-content-available-width)]",
          className
        )}
        position={position}
        {...props}
      >
        <SelectScrollUpButton />
        {searchable && (
          <div className="flex items-center border-b px-3 py-2 rtl:flex-row-reverse">
            <Search className="h-4 w-4 shrink-0 opacity-50 mr-2 rtl:mr-0 rtl:ml-2" />
            <Input
              ref={searchInputRef}
              placeholder="Search..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="h-8 border-0 p-0 focus-visible:ring-0 focus-visible:ring-offset-0 rtl:text-right"
              autoFocus
            />
          </div>
        )}
        <SelectPrimitive.Viewport
          className={cn(
            "p-1 overflow-y-auto",
            position === "popper" &&
              "h-[var(--radix-select-trigger-height)] w-full min-w-[var(--radix-select-trigger-width)] max-w-[--radix-select-content-available-width]"
          )}
        >
          {filteredChildren}
        </SelectPrimitive.Viewport>
        <SelectScrollDownButton />
      </SelectPrimitive.Content>
    </SelectPrimitive.Portal>
  )
})
SelectContent.displayName = SelectPrimitive.Content.displayName

const SelectLabel = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.Label>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.Label>
>(({ className, ...props }, ref) => (
  <SelectPrimitive.Label
    ref={ref}
    className={cn("py-1.5 ps-8 pe-2 text-sm font-semibold", className)}
    {...props}
  />
))
SelectLabel.displayName = SelectPrimitive.Label.displayName

const SelectItem = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.Item>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.Item>
>(({ className, children, ...props }, ref) => (
  <SelectPrimitive.Item
    ref={ref}
    className={cn(
      "relative flex w-full cursor-default select-none items-center rounded-sm py-1.5 ps-8 pe-2 text-sm outline-none focus:bg-accent focus:text-accent-foreground data-[disabled]:pointer-events-none data-[disabled]:opacity-50 break-words",
      className
    )}
    {...props}
  >
    <span className="absolute start-2 top-1/2 -translate-y-1/2 flex h-4 w-4 items-center justify-center">
      <SelectPrimitive.ItemIndicator className="flex items-center justify-center">
        <Check className="h-4 w-4" />
      </SelectPrimitive.ItemIndicator>
    </span>

    <SelectPrimitive.ItemText className="break-words">{children}</SelectPrimitive.ItemText>
  </SelectPrimitive.Item>
))
SelectItem.displayName = SelectPrimitive.Item.displayName

const SelectSeparator = React.forwardRef<
  React.ElementRef<typeof SelectPrimitive.Separator>,
  React.ComponentPropsWithoutRef<typeof SelectPrimitive.Separator>
>(({ className, ...props }, ref) => (
  <SelectPrimitive.Separator
    ref={ref}
    className={cn("-mx-1 my-1 h-px bg-muted", className)}
    {...props}
  />
))
SelectSeparator.displayName = SelectPrimitive.Separator.displayName

export {
  Select,
  SelectGroup,
  SelectValue,
  SelectTrigger,
  SelectContent,
  SelectLabel,
  SelectItem,
  SelectSeparator,
  SelectScrollUpButton,
  SelectScrollDownButton,
}