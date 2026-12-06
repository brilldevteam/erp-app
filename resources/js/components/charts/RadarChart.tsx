import React from 'react';
import { RadarChart as RechartsRadarChart, PolarGrid, PolarAngleAxis, PolarRadiusAxis, Radar, ResponsiveContainer, Legend, Tooltip } from 'recharts';

interface RadarChartProps {
  data: any[];
  dataKey: string;
  angleKey: string;
  title?: string;
  color?: string;
  showLegend?: boolean;
  showTooltip?: boolean;
  showDots?: boolean;
  height?: number;
  radars?: Array<{
    dataKey: string;
    color: string;
    name?: string;
  }>;
  gridType?: 'polygon' | 'circle';
  showGrid?: boolean;
  showLines?: boolean;
  fillOpacity?: number;
  strokeWidth?: number;
}

export const RadarChart: React.FC<RadarChartProps> = ({
  data,
  dataKey,
  angleKey,
  title,
  color = '#3b82f6',
  showLegend = false,
  showTooltip = false,
  showDots = false,
  height = 350,
  radars = [],
  gridType = 'polygon',
  showGrid = true,
  showLines = true,
  fillOpacity = 0.6,
  strokeWidth = 2
}) => {
  const isDark = typeof window !== 'undefined' && (document.documentElement.classList.contains('dark') || document.body.classList.contains('dark'));
  const isRTL = typeof window !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));

  const renderRadars = () => {
    if (radars.length > 0) {
      return radars.map((radar) => (
        <Radar
          key={radar.dataKey}
          name={radar.name || radar.dataKey}
          dataKey={radar.dataKey}
          stroke={radar.color}
          fill={radar.color}
          fillOpacity={fillOpacity}
          strokeWidth={strokeWidth}
          dot={showDots}
        />
      ));
    }
    
    return (
      <Radar
        dataKey={dataKey}
        stroke={color}
        fill={color}
        fillOpacity={fillOpacity}
        strokeWidth={strokeWidth}
        dot={showDots}
      />
    );
  };

  return (
    <ResponsiveContainer width="100%" height={height}>
      <RechartsRadarChart data={data} margin={{ top: 20, right: 20, bottom: 20, left: 20 }}>
        {showGrid && (
          <PolarGrid 
            gridType={gridType}
            radialLines={showLines}
            stroke={isDark ? '#475569' : '#e5e7eb'}
          />
        )}
        <PolarAngleAxis dataKey={angleKey} tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} />
        <PolarRadiusAxis angle={90} domain={[0, 'dataMax']} stroke={isDark ? '#475569' : '#e5e7eb'} tick={false} />
        {renderRadars()}
        {showTooltip && (
          <Tooltip 
            contentStyle={{ 
              backgroundColor: isDark ? '#1e293b' : '#ffffff', 
              border: `1px solid ${isDark ? '#475569' : '#e5e7eb'}`, 
              borderRadius: '0.5rem',
              color: isDark ? '#f1f5f9' : '#111827',
              boxShadow: isDark ? '0 10px 15px -3px rgba(0, 0, 0, 0.3)' : '0 10px 15px -3px rgba(0, 0, 0, 0.1)',
              direction: isRTL ? 'rtl' : 'ltr'
            }}
            labelStyle={{ color: isDark ? '#cbd5e1' : '#6b7280', textAlign: isRTL ? 'right' : 'left' }}
          />
        )}
        {showLegend && <Legend wrapperStyle={{ color: isDark ? '#cbd5e1' : '#374151', direction: isRTL ? 'rtl' : 'ltr' }} />}
      </RechartsRadarChart>
    </ResponsiveContainer>
  );
};