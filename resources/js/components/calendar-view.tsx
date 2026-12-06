import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { usePage } from '@inertiajs/react'
import FullCalendar from '@fullcalendar/react'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import interactionPlugin from '@fullcalendar/interaction'

interface CalendarEvent {
  id: number
  title: string
  startDate: string | null
  endDate: string | null
  time: string
  color: string | null
  [key: string]: any
}

interface CalendarViewProps {
  events: CalendarEvent[]
  onEventClick?: (event: CalendarEvent) => void
  onDateClick?: (date: Date) => void
  onMonthChange?: (month: string) => void
  height?: number | string
}

function useLayoutDirection(): 'ltr' | 'rtl' {
  let sharedDirection: string | undefined
  try {
    sharedDirection = (usePage().props as any)?.auth?.layout_direction
  } catch {
    sharedDirection = undefined
  }

  if (sharedDirection === 'rtl') return 'rtl'
  if (sharedDirection === 'ltr') return 'ltr'

  if (typeof document === 'undefined') return 'ltr'

  const { documentElement: root, body } = document
  const isRtl = root?.getAttribute('dir') === 'rtl'
    || body?.getAttribute('dir') === 'rtl'
    || root?.classList.contains('rtl')
    || body?.classList.contains('rtl')

  return isRtl ? 'rtl' : 'ltr'
}

export default function CalendarView({ events, onEventClick, onDateClick, onMonthChange, height = 'auto' }: CalendarViewProps) {
  const { t } = useTranslation()
  const direction = useLayoutDirection()
  const [isInitialized, setIsInitialized] = useState(false)



  const calendarEvents = useMemo(() => {
    return events
      .filter(event => event.startDate != null && event.endDate != null && event.color != null)
      .map(event => {
        const endDate = new Date(event.endDate!);

        const calendarEndDate = event.startDate !== event.endDate
          ? new Date(endDate.getTime() + 24 * 60 * 60 * 1000).toISOString().split('T')[0]
          : undefined;

        return {
          id: event.id.toString(),
          title: event.title,
          start: event.startDate ?? undefined,
          end: calendarEndDate,
          allDay: true,
          backgroundColor: event.color ?? undefined,
          borderColor: event.color ?? undefined,
          extendedProps: event
        };
      })
  }, [events])

  const handleEventClick = (info: any) => {
    onEventClick?.(info.event.extendedProps)
  }

  const handleDateClick = (info: any) => {
    onDateClick?.(new Date(info.dateStr))
  }

  return (
    <div className="fullcalendar-container" style={{ overflow: 'visible' }}>
      <FullCalendar
        plugins={[dayGridPlugin, timeGridPlugin, interactionPlugin]}
        initialView="dayGridMonth"
        direction={direction}
        headerToolbar={{
          left: 'prev,next today',
          center: 'title',
          right: 'dayGridMonth,timeGridWeek,timeGridDay'
        }}
        events={calendarEvents}
        height={height}
        eventClick={handleEventClick}
        dateClick={handleDateClick}
        datesSet={(info) => {
          if (isInitialized) {
            const month = info.start.toISOString().slice(0, 7);
            onMonthChange?.(month);
          } else {
            setIsInitialized(true);
          }
        }}
        dayMaxEventRows={3}
        moreLinkText={t('more')}
        allDayText={t('All day')}
        eventMaxStack={3}
      />
      
      <style>{`
        .fullcalendar-container {
          overflow: visible !important;
        }
        
        .fullcalendar-container .fc {
          font-family: inherit;
          border: 1px solid #e2e8f0;
          border-radius: 0.5rem;
          overflow: visible !important;
          background: white;
        }
        
        .dark .fullcalendar-container .fc {
          background: hsl(var(--card));
          border-color: hsl(var(--border));
          color: hsl(var(--card-foreground));
        }
        
        .dark .fullcalendar-container .fc-toolbar-title {
          color: hsl(var(--card-foreground));
        }
        
        .dark .fullcalendar-container .fc-col-header-cell {
          background: hsl(var(--muted));
          border-color: hsl(var(--border));
          color: hsl(var(--muted-foreground));
        }
        
        .dark .fullcalendar-container .fc-daygrid-day {
          border-color: hsl(var(--border));
        }
        
        .dark .fullcalendar-container .fc-daygrid-day:hover {
          background: hsl(var(--muted));
        }
        
        .dark .fullcalendar-container .fc-daygrid-day-number {
          color: hsl(var(--muted-foreground));
        }
        
        .dark .fullcalendar-container .fc-toolbar {
          border-color: hsl(var(--border));
        }
        
        .fullcalendar-container .fc-toolbar {
          margin-bottom: 0;
          padding: 1rem;
          border-bottom: 1px solid #e2e8f0;
        }
        
        @media (max-width: 768px) {
          .fullcalendar-container .fc-toolbar {
            padding: 0.5rem;
            flex-direction: column;
            gap: 0.5rem;
          }
          
          .fullcalendar-container .fc-toolbar-chunk {
            display: flex;
            justify-content: center;
          }
          
          .fullcalendar-container .fc-button {
            padding: 0.375rem 0.5rem;
            font-size: 0.75rem;
          }
          
          .fullcalendar-container .fc-toolbar-title {
            font-size: 1rem;
            text-align: center;
          }
          
          .fullcalendar-container .fc-view-harness {
            padding: 0.5rem;
          }
          
          .fullcalendar-container .fc-daygrid-day-number {
            padding: 0.25rem;
            font-size: 0.75rem;
          }
          
          .fullcalendar-container .fc-event {
            padding: 0.25rem 0.5rem;
            font-size: 0.7rem;
            margin: 0.125rem;
            min-height: 1.5rem;
          }
          
          .fullcalendar-container .fc-event-title {
            font-size: 0.7rem;
          }
          
          .fullcalendar-container .fc-col-header-cell {
            padding: 0.5rem 0.25rem;
            font-size: 0.75rem;
          }
        }
        
        .fullcalendar-container .fc-toolbar-title {
          font-size: 1.25rem;
          font-weight: 600;
          color: #1f2937;
        }
        
        .fullcalendar-container .fc-button {
          background: hsl(var(--primary));
          border: 1px solid hsl(var(--primary));
          color: white;
          padding: 0.5rem 0.75rem;
          border-radius: 0.5rem;
          font-size: 0.875rem;
          text-transform: capitalize;
        }
        
        .fullcalendar-container .fc-button:hover {
          background: hsl(var(--primary) / 0.9) !important;
          border-color: hsl(var(--primary) / 0.9) !important;
        }
        
        .fullcalendar-container .fc-button-active {
          background: hsl(var(--primary)) !important;
          border-color: hsl(var(--primary)) !important;
        }
        
        .fullcalendar-container .fc-view-harness {
          padding: 1rem;
          overflow: visible !important;
        }
        
        .fullcalendar-container .fc-daygrid-day {
          cursor: pointer;
          border: 1px solid #e2e8f0;
          transition: all 0.2s ease;
          overflow: visible !important;
        }
        
        .fullcalendar-container .fc-daygrid-day:first-child {
          border-left: 1px solid #e2e8f0;
        }
        
        .fullcalendar-container .fc-daygrid-day:hover {
          background: #f8fafc;
        }
        
        .fullcalendar-container .fc-daygrid-day-number {
          color: #475569;
          font-weight: 600;
          padding: 0.5rem;
          font-size: 0.875rem;
        }
        
        .fullcalendar-container .fc-event {
          border-radius: 0.375rem;
          padding: 0.375rem 0.75rem;
          font-size: 0.8rem;
          border: none;
          margin: 0.25rem;
          min-height: 2rem;
          display: flex;
          align-items: center;
          cursor: pointer;
          transition: opacity 0.2s ease;
        }
        
        .fullcalendar-container .fc-event:hover {
          opacity: 0.9;
        }
        
        .fullcalendar-container .fc-daygrid-event {
          white-space: nowrap;
          overflow: hidden;
          text-overflow: ellipsis;
          width: 100%;
        }
        
        .fullcalendar-container .fc-event-title {
          font-weight: 600;
          font-size: 0.8rem;
          line-height: 1.3;
          white-space: nowrap;
          overflow: hidden;
          text-overflow: ellipsis;
          width: 100%;
          color: white !important;
        }
        
        .fullcalendar-container .fc-event-main {
          width: 100%;
          display: flex;
          align-items: center;
        }
        
        .fullcalendar-container .fc-event-main-frame {
          width: 100%;
          display: flex;
          align-items: center;
        }
        
        .fullcalendar-container .fc-day-today {
          background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%) !important;
          border: 2px solid rgba(102, 126, 234, 0.3) !important;
        }
        
        .fullcalendar-container .fc-col-header-cell {
          background: #f8fafc;
          border: 1px solid #e2e8f0;
          font-weight: 600;
          color: #374151;
          padding: 0.75rem 0.5rem;
          font-size: 0.875rem;
        }
        
        .fullcalendar-container .fc-col-header-cell:first-child {
          border-left: 1px solid #e2e8f0;
        }
        
        .fullcalendar-container .fc-popover {
          z-index: 9999 !important;
          max-height: 400px;
          background: white;
          border: 1px solid #e2e8f0;
          border-radius: 0.5rem;
          box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }
        
        .dark .fullcalendar-container .fc-popover {
          background: hsl(var(--card));
          border-color: hsl(var(--border));
          box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.3);
        }
        
        .fullcalendar-container .fc-more-popover {
          z-index: 9999 !important;
          max-height: 400px;
          background: white;
          border: 1px solid #e2e8f0;
          border-radius: 0.5rem;
          box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }
        
        .dark .fullcalendar-container .fc-more-popover {
          background: hsl(var(--card));
          border-color: hsl(var(--border));
          box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.3);
        }
        
        .fullcalendar-container .fc-popover-header {
          background: #f8fafc;
          border-bottom: 1px solid #e2e8f0;
          padding: 0.75rem;
          font-weight: 600;
          color: #1f2937;
        }
        
        .dark .fullcalendar-container .fc-popover-header {
          background: hsl(var(--muted));
          border-bottom-color: hsl(var(--border));
          color: hsl(var(--muted-foreground));
        }
        
        .fullcalendar-container .fc-popover-body {
          max-height: 350px;
          overflow-y: auto;
          overflow-x: hidden;
          background: white;
          color: #1f2937;
        }
        
        .dark .fullcalendar-container .fc-popover-body {
          background: hsl(var(--card));
          color: hsl(var(--card-foreground));
        }
        
        .fullcalendar-container .fc-daygrid-event-harness {
          margin-bottom: 2px;
        }
        
        .fullcalendar-container .fc-daygrid-body,
        .fullcalendar-container .fc-scrollgrid,
        .fullcalendar-container .fc-scrollgrid-section,
        .fullcalendar-container .fc-scroller {
          overflow: visible !important;
        }
        
        .fullcalendar-container .fc-popover-body::-webkit-scrollbar {
          width: 6px;
        }
        
        .fullcalendar-container .fc-popover-body::-webkit-scrollbar-track {
          background: #f1f1f1;
          border-radius: 3px;
        }
        
        .dark .fullcalendar-container .fc-popover-body::-webkit-scrollbar-track {
          background: hsl(var(--muted));
        }
        
        .fullcalendar-container .fc-popover-body::-webkit-scrollbar-thumb {
          background: #888;
          border-radius: 3px;
        }
        
        .dark .fullcalendar-container .fc-popover-body::-webkit-scrollbar-thumb {
          background: hsl(var(--muted-foreground));
        }
        
        .fullcalendar-container .fc-popover-body::-webkit-scrollbar-thumb:hover {
          background: #555;
        }
        
        .dark .fullcalendar-container .fc-popover-body::-webkit-scrollbar-thumb:hover {
          background: hsl(var(--foreground));
        }
        
        .fullcalendar-container .fc-popover .fc-event {
          background: white;
          border: 1px solid #e2e8f0;
          color: #1f2937;
        }
        
        .dark .fullcalendar-container .fc-popover .fc-event {
          background: hsl(var(--muted));
          border-color: hsl(var(--border));
          color: hsl(var(--card-foreground));
        }
        
        .fullcalendar-container .fc-popover .fc-event-title {
          color: inherit;
        }
      
      `}</style>
    </div>
  )
}