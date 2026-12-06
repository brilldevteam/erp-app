import React from 'react';
import { BarChart as RechartsBarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer, Cell } from 'recharts';

interface BarChartProps {
  data: any[];
  dataKey: string;
  xAxisKey: string;
  color?: string;
  horizontal?: boolean;
  stacked?: boolean;
  showLegend?: boolean;
  showGrid?: boolean;
  showTooltip?: boolean;
  height?: number;
  bars?: Array<{
    dataKey: string;
    color: string;
    name?: string;
  }>;
  activeIndex?: number;
  negative?: boolean;
  yAxisWidth?: number;
  xAxisAngle?: number;
  xAxisHeight?: number;
  xAxisInterval?: number | 'preserveStart' | 'preserveEnd' | 'preserveStartEnd';
  xAxisTextAnchor?: 'start' | 'middle' | 'end';
  cursor?: boolean | object;
}

export const BarChart: React.FC<BarChartProps> = ({
  data,
  dataKey,
  xAxisKey,
  color = '#3b82f6',
  horizontal = false,
  stacked = false,
  showLegend = false,
  showGrid = true,
  showTooltip = true,
  height = 350,
  bars = [],
  activeIndex,
  negative = false,
  yAxisWidth,
  xAxisAngle,
  xAxisHeight,
  xAxisInterval,
  xAxisTextAnchor,
  cursor
}) => {
  const isDark = typeof window !== 'undefined' && (document.documentElement.classList.contains('dark') || document.body.classList.contains('dark'));
  const isRTL = typeof window !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));

  const getMaxValue = () => {
    let max = 0;
    data.forEach((item: any) => {
      if (bars.length > 0) {
        bars.forEach((bar: any) => {
          const val = parseFloat(item[bar.dataKey]) || 0;
          max = Math.max(max, val);
        });
      } else {
        const val = parseFloat(item[dataKey]) || 0;
        max = Math.max(max, val);
      }
    });
    return max;
  };

  const maxValue = getMaxValue();
  const maxValueStr = maxValue.toLocaleString();
  
  // Calculate dynamic width based on actual string length of formatted value
  let dynamicYAxisWidth = 40;
  if (!horizontal && maxValueStr.length > 6) {
    dynamicYAxisWidth = 25 + (maxValueStr.length - 6) * 5;
    dynamicYAxisWidth = Math.min(dynamicYAxisWidth, 85);
  }
  
  const finalYAxisWidth = yAxisWidth || dynamicYAxisWidth;
  
  const hasAngle = xAxisAngle !== undefined && xAxisAngle !== 0;
  // Use consistent angle and 'end' anchor in both LTR and RTL, while ensuring the chart SVG
  // renders with direction: 'ltr' so browser CSS does not reverse SVG text-anchor behavior.
  const effectiveAngle = hasAngle ? xAxisAngle : undefined;
  const effectiveTextAnchor = xAxisTextAnchor || (hasAngle ? 'end' : undefined);

  const finalXAxisHeight = xAxisHeight || (hasAngle ? 100 : 45);
  const finalInterval = xAxisInterval !== undefined ? xAxisInterval : (hasAngle ? 0 : undefined);

  let chartMargin: any;
  if (horizontal) {
    chartMargin = isRTL 
      ? { left: 12, right: 80, top: 10, bottom: 10 }
      : { left: 80, right: 12, top: 10, bottom: 10 };
  } else {
    const extraSideMargin = hasAngle ? 35 : 0;
    const bottomMargin = hasAngle ? 25 : 10;
    chartMargin = isRTL
      ? { left: Math.max(finalYAxisWidth, 40) + extraSideMargin, right: finalYAxisWidth + 15, top: 10, bottom: bottomMargin }
      : { left: finalYAxisWidth + extraSideMargin, right: 15 + extraSideMargin, top: 10, bottom: bottomMargin };
  }

  const layout = horizontal ? { layout: 'horizontal' as const } : {};

  return (
    <div className="w-full h-full" dir="ltr">
      <ResponsiveContainer width="100%" height={height}>
        <RechartsBarChart data={data} margin={chartMargin} style={{ direction: 'ltr' }} {...layout}>
          {showGrid && <CartesianGrid vertical={false} stroke={isDark ? '#475569' : '#e5e7eb'} />}
          {horizontal ? (
            <>
              <XAxis type="number" domain={negative ? ['dataMin', 'dataMax'] : [0, 'dataMax']} tickLine={false} axisLine={false} tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} orientation={isRTL ? 'top' : 'bottom'} />
              <YAxis type="category" dataKey={xAxisKey} tickLine={false} axisLine={false} width={70} tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} orientation={isRTL ? 'right' : 'left'} />
            </>
          ) : (
            <>
              <XAxis
                dataKey={xAxisKey}
                tickLine={false}
                axisLine={false}
                tickMargin={hasAngle ? 8 : 8}
                height={finalXAxisHeight}
                interval={finalInterval}
                angle={effectiveAngle}
                textAnchor={effectiveTextAnchor}
                tick={{
                  fill: isDark ? '#9ca3af' : '#6b7280',
                  fontSize: 12,
                  textAnchor: effectiveTextAnchor,
                  style: { direction: 'ltr' }
                }}
                reversed={isRTL}
              />
              <YAxis domain={negative ? ['dataMin', 'dataMax'] : [0, 'dataMax']} tickLine={false} axisLine={false} tickMargin={8} width={finalYAxisWidth} tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} orientation={isRTL ? 'right' : 'left'} />
            </>
          )}
          {showTooltip && (
            <Tooltip 
              cursor={cursor !== undefined ? cursor : { fill: isDark ? 'rgba(255, 255, 255, 0.14)' : 'rgba(0, 0, 0, 0.06)' }}
              contentStyle={{ 
                backgroundColor: isDark ? '#1e293b' : '#ffffff', 
                border: `1px solid ${isDark ? '#475569' : '#e5e7eb'}`, 
                borderRadius: '0.5rem',
                color: isDark ? '#f1f5f9' : '#111827',
                boxShadow: isDark ? '0 10px 15px -3px rgba(0, 0, 0, 0.3)' : '0 10px 15px -3px rgba(0, 0, 0, 0.1)',
                direction: isRTL ? 'rtl' : 'ltr'
              }}
              labelStyle={{ color: isDark ? '#cbd5e1' : '#6b7280', textAlign: isRTL ? 'right' : 'left' }}
              formatter={bars.length > 0 ? undefined : (value: any, name: any) => [value, name || 'Value']}
              labelFormatter={(label: any) => `${label}`}
            />
          )}
          {showLegend && <Legend wrapperStyle={{ color: isDark ? '#cbd5e1' : '#374151', paddingTop: '20px', direction: isRTL ? 'rtl' : 'ltr' }} />}
          {bars.length > 0 ? bars.map((bar) => (
            <Bar
              key={bar.dataKey}
              dataKey={bar.dataKey}
              stackId={stacked ? "1" : undefined}
              fill={bar.color}
              radius={4}
            />
          )) : (
            <Bar dataKey={dataKey} fill={color} radius={4}>
              {activeIndex !== undefined && data.map((entry, index) => (
                <Cell key={`cell-${index}`} fill={index === activeIndex ? '#10b981' : color} />
              ))}
            </Bar>
          )}
        </RechartsBarChart>
      </ResponsiveContainer>
    </div>
  );
};
