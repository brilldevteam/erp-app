"use client"

import * as React from "react"
import * as DialogPrimitive from "@radix-ui/react-dialog"
import { X } from "lucide-react"

import { cn } from "@/lib/utils"

// Where the last click happened, so a dialog can grow out of the button that
// opened it. Ignored when stale (opened by keyboard or programmatically).
let lastPointer: { x: number; y: number; t: number } | null = null
if (typeof window !== "undefined") {
  window.addEventListener("pointerdown", (e) => {
    lastPointer = { x: e.clientX, y: e.clientY, t: Date.now() }
  }, true)
}

export const setDialogOrigin = (node: HTMLElement | null) => {
  if (!node) return
  const fresh = lastPointer && Date.now() - lastPointer.t < 1000
  node.style.setProperty("--dialog-from-x", fresh ? `${lastPointer!.x - window.innerWidth / 2}px` : "0px")
  node.style.setProperty("--dialog-from-y", fresh ? `${lastPointer!.y - window.innerHeight / 2}px` : "0px")
}

const Dialog = DialogPrimitive.Root

const DialogTrigger = DialogPrimitive.Trigger

const DialogPortal = DialogPrimitive.Portal

const DialogClose = DialogPrimitive.Close

const DialogOverlay = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Overlay>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Overlay
    ref={ref}
    className={cn(
      "fixed inset-0 z-50 bg-black/80 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0",
      className
    )}
    {...props}
  />
))
DialogOverlay.displayName = DialogPrimitive.Overlay.displayName

// Open / close animation of the dialog box (keyframes in tailwind.config.js)
export const dialogPopClass =
  "data-[state=open]:animate-dialog-pop-in data-[state=closed]:animate-dialog-pop-out motion-reduce:![animation-duration:1ms]"

// Header, form and footer fade in one after another once the box has landed
export const dialogStaggerClass =
  "[&>*]:animate-dialog-content-rise [&>*]:![animation-delay:160ms] [&>*:nth-child(2)]:![animation-delay:220ms] [&>*:nth-child(n+3)]:![animation-delay:280ms] motion-reduce:[&>*]:![animation-duration:1ms] motion-reduce:[&>*]:![animation-delay:0ms]"

const DialogContent = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content>
>(({ className, children, ...props }, ref) => (
  <DialogPortal>
    <DialogOverlay />
    <DialogPrimitive.Content
      ref={(node) => {
        setDialogOrigin(node)
        if (typeof ref === "function") ref(node)
        else if (ref) ref.current = node
      }}
      className={cn(
        dialogPopClass,
        "fixed left-[50%] top-[50%] z-50 grid w-full max-w-lg translate-x-[-50%] translate-y-[-50%] gap-0 border-0 bg-background shadow-[0_20px_60px_-15px_rgba(0,0,0,0.3)] rounded-2xl max-h-[90vh] overflow-hidden ring-1 ring-gray-200/50 dark:ring-gray-800/50",
        className
      )}
      {...props}
    >
      <div className={cn(dialogStaggerClass, "overflow-y-auto max-h-[calc(90vh)] scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-transparent [&>form]:px-6 [&>form]:pt-1 [&>form]:pb-5 [&>form:has(+*)]:pb-0 [&>*:not(form)]:px-6 [&>*:not(form)]:py-5")}>
        {children}
      </div>
      <DialogPrimitive.Close className="absolute right-5 top-5 rtl:right-auto rtl:left-5 rounded-full p-2 text-gray-500 dark:text-gray-400 opacity-70 ring-offset-background transition-all duration-200 hover:opacity-100 hover:text-gray-900 dark:hover:text-gray-100 hover:scale-110 hover:rotate-90 focus:outline-none focus:ring-2 focus:ring-gray-400 focus:ring-offset-2 disabled:pointer-events-none z-50">
        <X className="h-4 w-4" />
        <span className="sr-only">Close</span>
      </DialogPrimitive.Close>
    </DialogPrimitive.Content>
  </DialogPortal>
))
DialogContent.displayName = DialogPrimitive.Content.displayName

const DialogHeader = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "flex flex-col space-y-1.5 text-start px-6 pt-5 pb-4 bg-gradient-to-br from-gray-50/80 via-white to-gray-50/50 border-b border-gray-100 dark:from-gray-900/80 dark:via-gray-950 dark:to-gray-900/50 dark:border-gray-800",
      className
    )}
    {...props}
  />
)
DialogHeader.displayName = "DialogHeader"

const DialogFooter = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "flex flex-col-reverse sm:flex-row sm:justify-end sm:space-x-2 px-6 py-5 bg-gray-50/50 border-t border-gray-100 dark:bg-gray-900/50 dark:border-gray-800",
      className
    )}
    {...props}
  />
)
DialogFooter.displayName = "DialogFooter"

const DialogTitle = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Title>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Title
    ref={ref}
    className={cn(
      "text-lg font-bold leading-tight tracking-tight text-gray-900 dark:text-gray-100",
      className
    )}
    {...props}
  />
))
DialogTitle.displayName = DialogPrimitive.Title.displayName

const DialogDescription = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Description>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description
    ref={ref}
    className={cn("text-sm text-gray-600 dark:text-gray-400 leading-relaxed", className)}
    {...props}
  />
))
DialogDescription.displayName = DialogPrimitive.Description.displayName

// Helper component to wrap form content with proper spacing
const DialogBody = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "px-6 py-5",
      className
    )}
    {...props}
  />
)
DialogBody.displayName = "DialogBody"

export {
  Dialog,
  DialogPortal,
  DialogOverlay,
  DialogClose,
  DialogTrigger,
  DialogContent,
  DialogHeader,
  DialogFooter,
  DialogTitle,
  DialogDescription,
  DialogBody,
}
