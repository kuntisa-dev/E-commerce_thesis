// Adapted from the shadcn/ui New York button.
import * as React from "react";
import { Slot } from "@radix-ui/react-slot";
import { cva, type VariantProps } from "class-variance-authority";
import { twMerge } from "tailwind-merge";
import { clsx } from "clsx";
const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 rounded-full font-bold transition-colors disabled:opacity-60 disabled:cursor-wait [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default: "bg-primary text-white hover:bg-ink",
        outline: "border border-line bg-white hover:bg-tint text-ink",
        ghost: "hover:bg-tint text-ink",
        secondary: "bg-tint text-primary hover:bg-[#d5e4ff]",
        destructive: "bg-red-800 hover:bg-red-900 text-white",
      },
      size: {
        default: "min-h-11 px-5 py-2 text-[15px]",
        lg: "min-h-14 px-7 py-3 text-[17px]",
        sm: "min-h-10 px-4 text-sm",
        icon: "size-11",
      },
    },
    defaultVariants: { variant: "default", size: "default" },
  },
);
export function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : "button";
  return (
    <Comp
      data-slot="button"
      className={twMerge(clsx(buttonVariants({ variant, size }), className))}
      {...props}
    />
  );
}
