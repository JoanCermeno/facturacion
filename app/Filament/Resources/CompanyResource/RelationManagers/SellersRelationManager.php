<?php

namespace App\Filament\Resources\CompanyResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;

class SellersRelationManager extends RelationManager
{
    protected static string $relationship = 'sellers';

    protected static ?string $title = 'Vendedores';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('ci')
                    ->required()
                    ->numeric()
                    ->label('Cédula'),

                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->label('Nombre'),

                Forms\Components\TextInput::make('phone')
                    ->tel()
                    ->label('Teléfono'),

                Forms\Components\TextInput::make('commission')
                    ->required()
                    ->numeric()
                    ->suffix('%')
                    ->label('Comisión'),

                Forms\Components\Select::make('commission_type')
                    ->options([
                        'utility' => 'Sobre Utilidad',
                        'sale' => 'Sobre Venta',
                    ])
                    ->required()
                    ->label('Tipo de Comisión'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('ci')
                    ->label('Cédula')
                    ->searchable(),

                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable(),

                TextColumn::make('phone')
                    ->label('Teléfono'),

                TextColumn::make('commission')
                    ->label('Comisión')
                    ->suffix('%'),

                TextColumn::make('commission_type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'utility' => 'Sobre Utilidad',
                        'sale' => 'Sobre Venta',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'utility' => 'success',
                        'sale' => 'info',
                        default => 'gray',
                    }),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }
}